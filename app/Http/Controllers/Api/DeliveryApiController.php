<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AppHelper;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Delivery;
use App\Models\DeliveryLocationPoint;
use App\Support\GpsTrack;
use App\Services\Telegram\TelegramNotificationHub;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Intervention\Image\Exception\NotReadableException;
use Intervention\Image\Exception\NotSupportedException;
use Intervention\Image\Facades\Image;

class DeliveryApiController extends Controller
{
    const PROOF_UPLOAD_PATH = 'uploads/delivery-proofs/';
    const COMPLETION_SELFIE_UPLOAD_PATH = 'uploads/delivery-completion-selfies/';
    const ACTION_SELFIE_UPLOAD_PATH = 'uploads/delivery-action-selfies/';

    /**
     * Get driver's current active delivery (if any)
     */
    public function active(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $delivery = Delivery::with([
                'user:id,name,phone,avatar',
                'branch:id,name',
                'destinationBranch:id,name,address,phone,branch_location_latitude,branch_location_longitude',
            ])
                ->where('user_id', $user->id)
                ->whereIn('status', [Delivery::STATUS_PENDING, Delivery::STATUS_IN_TRANSIT, Delivery::STATUS_ARRIVED])
                ->latest()
                ->first();

            return response()->json([
                'status' => true,
                'message' => $delivery ? 'Active delivery found' : 'No active delivery',
                'status_code' => 200,
                'data' => $delivery,
                // GPS settings the app should use while tracking (top-level so `data` keeps its shape).
                'tracking_config' => GpsTrack::clientConfig('delivery'),
            ]);
        } catch (Exception $e) {
            return AppHelper::sendErrorResponse($e->getMessage(), 500);
        }
    }

    /**
     * List user's deliveries (active or history)
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $query = Delivery::with([
                'user:id,name,phone,avatar',
                'branch:id,name',
                'destinationBranch:id,name',
            ])
                ->where('user_id', $user->id);

            $status = $request->get('status', 'all');
            if ($status === 'active') {
                $query->whereIn('status', [Delivery::STATUS_PENDING, Delivery::STATUS_IN_TRANSIT, Delivery::STATUS_ARRIVED]);
            } elseif ($status === 'completed') {
                $query->whereIn('status', [Delivery::STATUS_DELIVERED, Delivery::STATUS_CANCELLED]);
            } elseif ($request->filled('status') && $status !== 'all') {
                $query->where('status', $status);
            }

            $perPage = (int) $request->get('per_page', 20);
            $deliveries = $query->orderBy('created_at', 'desc')->paginate($perPage);

            return response()->json([
                'status' => true,
                'message' => __('index.data_found'),
                'status_code' => 200,
                'data' => $deliveries->items(),
                'pagination' => [
                    'current_page' => $deliveries->currentPage(),
                    'last_page' => $deliveries->lastPage(),
                    'per_page' => $deliveries->perPage(),
                    'total' => $deliveries->total(),
                    'has_more' => $deliveries->hasMorePages(),
                ],
            ]);
        } catch (Exception $e) {
            return AppHelper::sendErrorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Get list of active branches for destination branch selection
     */
    public function branches(): JsonResponse
    {
        try {
            $branches = Branch::withoutGlobalScope('branch')
                ->where('is_active', 1)
                ->select('id', 'name', 'address', 'phone', 'branch_location_latitude', 'branch_location_longitude')
                ->orderBy('name')
                ->get()
                ->map(function ($b) {
                    return [
                        'id' => (int) $b->id,
                        'name' => $b->name,
                        'address' => $b->address ?? '',
                        'phone' => $b->phone ?? '',
                        'latitude' => $b->branch_location_latitude !== null ? (float) $b->branch_location_latitude : null,
                        'longitude' => $b->branch_location_longitude !== null ? (float) $b->branch_location_longitude : null,
                        'branch_location_latitude' => $b->branch_location_latitude !== null ? (float) $b->branch_location_latitude : null,
                        'branch_location_longitude' => $b->branch_location_longitude !== null ? (float) $b->branch_location_longitude : null,
                    ];
                });

            return response()->json([
                'status' => true,
                'message' => 'Branches retrieved successfully',
                'status_code' => 200,
                'data' => $branches,
            ]);
        } catch (Exception $e) {
            return AppHelper::sendErrorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Start a new delivery task and generate public tracking token
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'delivery_type' => ['nullable', 'string', 'in:customer,branch'],
                'destination_branch_id' => ['nullable', 'required_if:delivery_type,branch', 'integer', 'exists:branches,id'],
                'customer_name' => ['nullable', 'string', 'max:255'],
                'customer_phone' => ['nullable', 'string', 'max:50'],
                'destination_address' => ['nullable', 'string', 'max:500'],
                'destination_latitude' => ['nullable', 'numeric', 'between:-90,90'],
                'destination_longitude' => ['nullable', 'numeric', 'between:-180,180'],
                'origin_address' => ['nullable', 'string', 'max:500'],
                'origin_latitude' => ['nullable', 'numeric', 'between:-90,90'],
                'origin_longitude' => ['nullable', 'numeric', 'between:-180,180'],
                'invoice_number' => ['nullable', 'string', 'max:100'],
                'notes' => ['nullable', 'string'],
                'driver_selfie' => ['required', 'image', 'max:10240'],
                'product_photos' => ['nullable', 'array', 'max:5'],
                'product_photos.*' => ['image', 'max:10240'],
            ]);

            $user = $request->user();
            $activeDelivery = Delivery::where('user_id', $user->id)
                ->whereIn('status', [
                    Delivery::STATUS_PENDING,
                    Delivery::STATUS_IN_TRANSIT,
                    Delivery::STATUS_ARRIVED,
                ])
                ->latest()
                ->first();

            if ($activeDelivery) {
                return response()->json([
                    'status' => false,
                    'message' => 'មានការដឹកជញ្ជូនកំពុងដំណើរការ។ សូមបញ្ចប់វាមុនសិន។',
                    'status_code' => 409,
                    'data' => $activeDelivery,
                ], 409);
            }
            $token = 'kny_' . Str::random(24) . '_' . time();
            $today = Carbon::today()->format('ymd');
            $countToday = Delivery::whereDate('created_at', Carbon::today())->count() + 1;
            $trackingCode = 'DEL-' . $today . '-' . str_pad($countToday, 4, '0', STR_PAD_LEFT);

            // Auto-generate invoice number if empty
            $invoiceNumber = !empty($validated['invoice_number']) 
                ? trim($validated['invoice_number']) 
                : ('INV-' . $today . '-' . str_pad($countToday, 4, '0', STR_PAD_LEFT));

            $deliveryType = $validated['delivery_type'] ?? Delivery::TYPE_CUSTOMER;
            $destinationBranchId = $validated['destination_branch_id'] ?? null;
            $destLat = $validated['destination_latitude'] ?? null;
            $destLng = $validated['destination_longitude'] ?? null;
            $destAddress = $validated['destination_address'] ?? null;

            // If branch delivery, auto-fill destination coordinates and address from branch
            if ($deliveryType === Delivery::TYPE_BRANCH && $destinationBranchId) {
                $targetBranch = Branch::withoutGlobalScope('branch')->find($destinationBranchId);
                if ($targetBranch) {
                    $destLat = $destLat ?? $targetBranch->branch_location_latitude;
                    $destLng = $destLng ?? $targetBranch->branch_location_longitude;
                    $destAddress = $destAddress ?? ($targetBranch->address ?? $targetBranch->name);
                    if (empty($validated['customer_name'])) {
                        $validated['customer_name'] = 'សាខា៖ ' . $targetBranch->name;
                    }
                }
            }

            // Default to General Customer if empty
            $customerName = !empty($validated['customer_name']) 
                ? trim($validated['customer_name']) 
                : 'អតិថិជនទូទៅ (General Customer)';

            $customerPhone = !empty($validated['customer_phone']) 
                ? trim($validated['customer_phone']) 
                : '';

            $originLat = $validated['origin_latitude'] ?? null;
            $originLng = $validated['origin_longitude'] ?? null;

            // Handle Driver Selfie Upload
            $selfiePath = null;
            if ($request->hasFile('driver_selfie')) {
                $file = $request->file('driver_selfie');
                $filename = 'selfie_' . time() . '_' . Str::random(8) . '.' . $file->getClientOriginalExtension();
                $dir = public_path('uploads/deliveries/selfies');
                if (!file_exists($dir)) mkdir($dir, 0755, true);
                $file->move($dir, $filename);
                $selfiePath = 'uploads/deliveries/selfies/' . $filename;
            }

            // Handle Product Photos Upload (Multi-photos)
            $productPhotos = [];
            $photos = $request->file('product_photos');
            if ($photos) {
                if (!is_array($photos)) $photos = [$photos];
                $dir = public_path('uploads/deliveries/products');
                if (!file_exists($dir)) mkdir($dir, 0755, true);
                foreach ($photos as $idx => $photo) {
                    if ($photo instanceof \Illuminate\Http\UploadedFile) {
                        $filename = 'product_' . time() . '_' . $idx . '_' . Str::random(6) . '.' . $photo->getClientOriginalExtension();
                        $photo->move($dir, $filename);
                        $productPhotos[] = 'uploads/deliveries/products/' . $filename;
                    }
                }
            }

            Delivery::where('user_id', $user->id)
                ->where('internal_tracking_active', true)
                ->update([
                    'internal_tracking_active' => false,
                    'internal_tracking_status' => 'delivering',
                    'internal_tracking_next_branch_id' => null,
                    'internal_tracking_ended_at' => Carbon::now(),
                ]);

            $delivery = Delivery::create([
                'user_id' => $user->id,
                'branch_id' => $user->branch_id ?? null,
                'destination_branch_id' => $destinationBranchId,
                'delivery_type' => $deliveryType,
                'tracking_token' => $token,
                'tracking_code' => $trackingCode,
                'invoice_number' => $invoiceNumber,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'destination_address' => $destAddress,
                'destination_latitude' => $destLat,
                'destination_longitude' => $destLng,
                'origin_address' => $validated['origin_address'] ?? null,
                'origin_latitude' => $originLat,
                'origin_longitude' => $originLng,
                'current_latitude' => $originLat,
                'current_longitude' => $originLng,
                'last_ping_at' => Carbon::now(),
                'internal_tracking_active' => true,
                'internal_tracking_status' => 'delivering',
                'internal_tracking_next_branch_id' => null,
                'internal_tracking_started_at' => Carbon::now(),
                'internal_tracking_ended_at' => null,
                'status' => Delivery::STATUS_IN_TRANSIT,
                'started_at' => Carbon::now(),
                'expires_at' => Carbon::now()->addHours(48),
                'driver_selfie' => $selfiePath,
                'product_photos' => $productPhotos,
                'notes' => $validated['notes'] ?? null,
            ]);

            $delivery->load([
                'user:id,name,phone,avatar',
                'branch:id,name',
                'destinationBranch:id,name,address,phone,branch_location_latitude,branch_location_longitude',
            ]);

            // Initialize cache
            Cache::put("delivery_loc_{$delivery->id}", [
                'lat' => $originLat,
                'lng' => $originLng,
                'heading' => 0.0,
                'speed' => 0.0,
                'status' => Delivery::STATUS_IN_TRANSIT,
                'updated_at' => Carbon::now()->toIso8601String(),
            ], 86400);

            TelegramNotificationHub::notifyDeliveryUpdate($delivery, 'started');

            return response()->json([
                'status' => true,
                'message' => 'ការដឹកជញ្ជូនត្រូវបានចាប់ផ្តើមដោយជោគជ័យ (Delivery started successfully)',
                'status_code' => 201,
                'data' => $delivery,
            ], 201);
        } catch (Exception $e) {
            return AppHelper::sendErrorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Driver pings live GPS location (15-30 seconds interval)
     */
    public function pingLocation(Request $request, $id = null): JsonResponse
    {
        try {
            $deliveryId = $request->input('delivery_id') ?? $id ?? $request->route('id');

            // Single point (legacy app) or a batch of points buffered on the phone.
            $validated = $request->validate([
                'latitude' => ['required_without:points', 'numeric', 'between:-90,90'],
                'longitude' => ['required_without:points', 'numeric', 'between:-180,180'],
                'heading' => ['nullable', 'numeric'],
                'speed' => ['nullable', 'numeric'],
                'accuracy' => ['nullable', 'numeric', 'min:0'],
                'recorded_at' => ['nullable', 'date'],
                'points' => ['nullable', 'array', 'min:1', 'max:200'],
                'points.*.latitude' => ['required', 'numeric', 'between:-90,90'],
                'points.*.longitude' => ['required', 'numeric', 'between:-180,180'],
                'points.*.recorded_at' => ['required', 'date'],
                'points.*.accuracy' => ['nullable', 'numeric', 'min:0'],
                'points.*.speed' => ['nullable', 'numeric'],
                'points.*.heading' => ['nullable', 'numeric'],
            ]);

            if (!$deliveryId) {
                return response()->json([
                    'status' => false,
                    'message' => 'Delivery ID is required',
                    'status_code' => 422,
                ], 422);
            }

            $user = $request->user();
            $delivery = Delivery::where('id', $deliveryId)
                ->where('user_id', $user->id)
                ->firstOrFail();

            if (!$delivery->is_active && !$delivery->internal_tracking_active) {
                return response()->json([
                    'status' => false,
                    'message' => 'ការតាមដានដំណើរនេះបានបញ្ចប់រួចហើយ (Tracking route already ended)',
                    'status_code' => 400,
                ], 400);
            }

            $now = Carbon::now();
            $rawPoints = $validated['points'] ?? [array_filter([
                'latitude' => $validated['latitude'],
                'longitude' => $validated['longitude'],
                'heading' => $validated['heading'] ?? null,
                'speed' => $validated['speed'] ?? null,
                'accuracy' => $validated['accuracy'] ?? null,
                'recorded_at' => $validated['recorded_at'] ?? $now->toIso8601String(),
            ], fn ($value) => $value !== null)];
            // Trust the phone's timestamp (points may be uploaded late), but never in the future or > 24h old.
            $rawPoints = collect($rawPoints)->map(function ($point) use ($now) {
                $at = Carbon::parse($point['recorded_at']);
                $point['recorded_at'] = ($at->gt($now) ? $now : $at)->toIso8601String();
                return $point;
            })->filter(fn ($point) => Carbon::parse($point['recorded_at'])->gte($now->copy()->subDay()))->values()->all();

            $lastStored = DeliveryLocationPoint::where('delivery_id', $delivery->id)
                ->orderByDesc('recorded_at')->first(['latitude', 'longitude', 'recorded_at']);
            $accepted = GpsTrack::accept($lastStored ? [
                'latitude' => $lastStored->latitude,
                'longitude' => $lastStored->longitude,
                'recorded_at' => $lastStored->recorded_at?->toIso8601String(),
            ] : null, $rawPoints);

            if ($accepted !== []) {
                DeliveryLocationPoint::insert(array_map(fn ($point) => [
                    'delivery_id' => $delivery->id,
                    'latitude' => $point['latitude'],
                    'longitude' => $point['longitude'],
                    'heading' => $point['heading'] ?? null,
                    'speed' => $point['speed'] ?? null,
                    'recorded_at' => Carbon::parse($point['recorded_at'])->setTimezone(config('app.timezone')),
                ], $accepted));
            }

            // The live marker follows the newest usable fix even when it was not stored (standing still).
            $maxAccuracy = (float) config('tracking.filter.max_accuracy_m', 100);
            $usable = array_values(array_filter(GpsTrack::normalize($rawPoints),
                fn ($point) => $maxAccuracy <= 0 || $point['accuracy_meters'] <= $maxAccuracy));
            usort($usable, fn ($a, $b) => Carbon::parse($a['recorded_at'])->getTimestamp() <=> Carbon::parse($b['recorded_at'])->getTimestamp());
            $current = end($usable) ?: null;
            $changes = ['last_ping_at' => $now];
            if ($current) {
                $changes += [
                    'current_latitude' => $current['latitude'],
                    'current_longitude' => $current['longitude'],
                    'heading' => $current['heading'] ?? null,
                    'speed' => $current['speed'] ?? null,
                ];
                Cache::put("delivery_loc_{$delivery->id}", [
                    'lat' => $current['latitude'],
                    'lng' => $current['longitude'],
                    'heading' => $current['heading'] ?? null,
                    'speed' => $current['speed'] ?? null,
                    'status' => $delivery->status,
                    'updated_at' => $now->toIso8601String(),
                ], 86400);
            }
            $delivery->update($changes);

            return response()->json([
                'status' => true,
                'message' => 'GPS ping recorded',
                'status_code' => 200,
                'data' => [
                    'received_points' => count($rawPoints),
                    'stored_points' => count($accepted),
                    'tracking_config' => GpsTrack::clientConfig('delivery'),
                ],
            ]);
        } catch (Exception $e) {
            return AppHelper::sendErrorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Mark delivery as delivered (with optional proof photo)
     */
    public function complete(Request $request, $id): JsonResponse
    {
        try {
            $user = $request->user();
            $delivery = Delivery::where('id', $id)
                ->where('user_id', $user->id)
                ->firstOrFail();

            $validated = $request->validate([
                'proof_photo' => ['nullable', 'file', 'max:15360', 'mimes:jpg,jpeg,png,webp'],
                'completion_selfie' => ['required', 'image', 'max:10240', 'mimes:jpg,jpeg,png,webp'],
                'notes' => ['nullable', 'string'],
            ]);

            $proofPath = null;
            $completionSelfiePath = null;
            if ($request->hasFile('completion_selfie')) {
                $file = $request->file('completion_selfie');
                $ext = strtolower($file->getClientOriginalExtension());
                $dir = public_path(self::COMPLETION_SELFIE_UPLOAD_PATH);
                if (!File::isDirectory($dir)) {
                    File::makeDirectory($dir, 0755, true, true);
                }
                $filename = time() . '_' . $delivery->id . '_selfie.' . $ext;
                $file->move($dir, $filename);
                $completionSelfiePath = self::COMPLETION_SELFIE_UPLOAD_PATH . $filename;
            }

            if ($request->hasFile('proof_photo')) {
                $file = $request->file('proof_photo');
                $ext = strtolower($file->getClientOriginalExtension());
                $dir = public_path(self::PROOF_UPLOAD_PATH);
                if (!File::isDirectory($dir)) {
                    File::makeDirectory($dir, 0755, true, true);
                }
                $filename = time() . '_' . $delivery->id . '_proof.' . $ext;
                $file->move($dir, $filename);
                $proofPath = self::PROOF_UPLOAD_PATH . $filename;
            }

            $now = Carbon::now();
            $delivery->update([
                'status' => Delivery::STATUS_DELIVERED,
                'completed_at' => $now,
                'proof_photo_path' => $proofPath ?: $delivery->proof_photo_path,
                'completion_selfie' => $completionSelfiePath ?: $delivery->completion_selfie,
                'internal_tracking_active' => $delivery->delivery_type === Delivery::TYPE_CUSTOMER,
                'internal_tracking_status' => $delivery->delivery_type === Delivery::TYPE_CUSTOMER
                    ? 'handover_complete'
                    : 'completed',
                'internal_tracking_ended_at' => $delivery->delivery_type === Delivery::TYPE_CUSTOMER
                    ? null
                    : $now,
                'notes' => $validated['notes'] ?? $delivery->notes,
            ]);

            Cache::put("delivery_loc_{$delivery->id}", [
                'lat' => $delivery->current_latitude,
                'lng' => $delivery->current_longitude,
                'heading' => $delivery->heading,
                'speed' => 0.0,
                'status' => Delivery::STATUS_DELIVERED,
                'updated_at' => $now->toIso8601String(),
            ], 86400);

            TelegramNotificationHub::notifyDeliveryUpdate($delivery, 'completed');

            $delivery->load(['user:id,name,phone,avatar', 'branch:id,name']);

            return response()->json([
                'status' => true,
                'message' => 'ទំនិញត្រូវបានប្រគល់ដោយជោគជ័យ (Delivered successfully)',
                'status_code' => 200,
                'data' => $delivery,
            ]);
        } catch (Exception $e) {
            return AppHelper::sendErrorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Mark delivery as arrived at destination branch
     */
    public function arrive(Request $request, $id): JsonResponse
    {
        try {
            $user = $request->user();
            $delivery = Delivery::where('id', $id)
                ->where('user_id', $user->id)
                ->firstOrFail();

            if (!$delivery->is_active) {
                return response()->json([
                    'status' => false,
                    'message' => 'ការដឹកជញ្ជូននេះមិនស្ថិតក្នុងស្ថានភាពសកម្មឡើយ (Delivery is not active)',
                    'status_code' => 400,
                ], 400);
            }

            $validated = $request->validate([
                'destination_branch_id' => ['nullable', 'integer'],
                'arrival_selfie' => ['required', 'image', 'max:10240', 'mimes:jpg,jpeg,png,webp'],
                'handover_goods' => ['nullable', 'boolean'],
                'complete_delivery' => ['nullable', 'boolean'],
                'latitude' => ['nullable', 'numeric'],
                'longitude' => ['nullable', 'numeric'],
                'notes' => ['nullable', 'string'],
            ]);

            $completesDelivery = $request->boolean('complete_delivery');
            if ($completesDelivery &&
                (int) $request->input('destination_branch_id') !== (int) $delivery->branch_id) {
                return response()->json([
                    'status' => false,
                    'message' => 'ការដឹកអាចបញ្ចប់បានតែនៅសាខាដើមប៉ុណ្ណោះ។',
                    'status_code' => 422,
                ], 422);
            }

            $selfiePath = $this->storeActionSelfie($request, $delivery, 'arrival');
            $now = Carbon::now();
            $actionNote = $completesDelivery
                ? 'មកដល់សាខាដើម និងបញ្ចប់ការដឹក Selfie: ' . $selfiePath
                : 'មកដល់សាខា Selfie: ' . $selfiePath;
            if ($request->boolean('handover_goods')) {
                $actionNote .= "\nប្រគល់ទំនិញនៅសាខារួចរាល់";
            }
            $updateData = [
                'status' => $completesDelivery ? Delivery::STATUS_DELIVERED : Delivery::STATUS_ARRIVED,
                'notes' => ($delivery->notes ? $delivery->notes . "\n" : '') . $actionNote,
            ];
            if ($completesDelivery) {
                $updateData['completed_at'] = $now;
                $updateData['completion_selfie'] = $selfiePath;
                $updateData['internal_tracking_active'] = false;
                $updateData['internal_tracking_status'] = 'completed';
                $updateData['internal_tracking_next_branch_id'] = null;
                $updateData['internal_tracking_ended_at'] = $now;
            }

            if (!empty($validated['destination_branch_id'])) {
                $targetBranch = Branch::withoutGlobalScope('branch')->find($validated['destination_branch_id']);
                if ($targetBranch) {
                    $updateData['destination_branch_id'] = $targetBranch->id;
                    $updateData['customer_name'] = 'សាខា៖ ' . $targetBranch->name;
                    $updateData['destination_address'] = $targetBranch->address ?? $targetBranch->name;
                    if (!empty($targetBranch->phone)) {
                        $updateData['customer_phone'] = $targetBranch->phone;
                    }
                    if ($targetBranch->branch_location_latitude !== null && $targetBranch->branch_location_longitude !== null) {
                        $updateData['destination_latitude'] = (float) $targetBranch->branch_location_latitude;
                        $updateData['destination_longitude'] = (float) $targetBranch->branch_location_longitude;
                    }
                }
            }

            if (isset($validated['latitude']) && isset($validated['longitude'])) {
                $updateData['current_latitude'] = (float) $validated['latitude'];
                $updateData['current_longitude'] = (float) $validated['longitude'];
                $updateData['last_ping_at'] = $now;
            }

            if (!empty($validated['notes'])) {
                $updateData['notes'] = $validated['notes'];
            }

            $delivery->update($updateData);

            Cache::put("delivery_loc_{$delivery->id}", [
                'lat' => $delivery->current_latitude,
                'lng' => $delivery->current_longitude,
                'heading' => $delivery->heading,
                'speed' => 0.0,
                'status' => $completesDelivery ? Delivery::STATUS_DELIVERED : Delivery::STATUS_ARRIVED,
                'updated_at' => $now->toIso8601String(),
            ], 86400);

            TelegramNotificationHub::notifyDeliveryUpdate($delivery, 'arrived', $selfiePath);
            if ($request->boolean('handover_goods')) {
                TelegramNotificationHub::notifyDeliveryUpdate($delivery, 'handed_over', $selfiePath);
            }
            if ($completesDelivery) {
                TelegramNotificationHub::notifyDeliveryUpdate($delivery, 'completed');
            }

            $delivery->load(['user:id,name,phone,avatar', 'branch:id,name', 'destinationBranch:id,name']);

            return response()->json([
                'status' => true,
                'message' => $completesDelivery
                    ? 'បានមកដល់សាខាដើម និងបញ្ចប់ការដឹកជញ្ជូនដោយជោគជ័យ (Returned to origin and completed)'
                    : ($request->boolean('handover_goods')
                        ? 'បានមកដល់ និងប្រគល់ទំនិញនៅសាខាដោយជោគជ័យ (Arrived and handed over at branch)'
                        : 'បានមកដល់សាខាគោលដៅដោយជោគជ័យ (Arrived at destination branch)'),
                'status_code' => 200,
                'data' => $delivery,
            ]);
        } catch (Exception $e) {
            return AppHelper::sendErrorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Record handover of goods at branch (with optional proof photo)
     */
    public function handover(Request $request, $id): JsonResponse
    {
        try {
            $user = $request->user();
            $delivery = Delivery::where('id', $id)
                ->where('user_id', $user->id)
                ->firstOrFail();

            if (!$delivery->is_active) {
                return response()->json([
                    'status' => false,
                    'message' => 'ការដឹកជញ្ជូននេះមិនស្ថិតក្នុងស្ថានភាពសកម្មឡើយ',
                    'status_code' => 400,
                ], 400);
            }

            $validated = $request->validate([
                'proof_photo' => ['nullable', 'file', 'max:15360', 'mimes:jpg,jpeg,png,webp'],
                'notes' => ['nullable', 'string'],
            ]);

            $proofPath = null;
            if ($request->hasFile('proof_photo')) {
                $file = $request->file('proof_photo');
                $ext = strtolower($file->getClientOriginalExtension());
                $dir = public_path(self::PROOF_UPLOAD_PATH);
                if (!File::isDirectory($dir)) {
                    File::makeDirectory($dir, 0755, true, true);
                }
                $filename = time() . '_' . $delivery->id . '_handover.' . $ext;
                $file->move($dir, $filename);
                $proofPath = self::PROOF_UPLOAD_PATH . $filename;
            }

            $updateData = [];
            if ($proofPath) {
                $updateData['proof_photo_path'] = $proofPath;
            }
            $handoverNote = !empty($validated['notes'])
                ? 'ប្រគល់ទំនិញ៖ ' . $validated['notes']
                : 'ប្រគល់ទំនិញរួចរាល់';
            $updateData['notes'] = ($delivery->notes ? $delivery->notes . "\n" : '') . $handoverNote;

            if (!empty($updateData)) {
                $delivery->update($updateData);
            }

            TelegramNotificationHub::notifyDeliveryUpdate($delivery, 'handed_over');

            $delivery->load(['user:id,name,phone,avatar', 'branch:id,name', 'destinationBranch:id,name']);

            return response()->json([
                'status' => true,
                'message' => 'បានប្រគល់ទំនិញដោយជោគជ័យ (Handed over goods)',
                'status_code' => 200,
                'data' => $delivery,
            ]);
        } catch (Exception $e) {
            return AppHelper::sendErrorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Driver departs from destination branch heading back to origin branch
     */
    public function departBranch(Request $request, $id): JsonResponse
    {
        try {
            $user = $request->user();
            $delivery = Delivery::where('id', $id)
                ->where('user_id', $user->id)
                ->firstOrFail();

            if (!$delivery->is_active) {
                return response()->json([
                    'status' => false,
                    'message' => 'ការដឹកជញ្ជូននេះមិនស្ថិតក្នុងស្ថានភាពសកម្មឡើយ (Delivery is not active)',
                    'status_code' => 400,
                ], 400);
            }

            $validated = $request->validate([
                'destination_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
                'departure_selfie' => ['required', 'image', 'max:10240', 'mimes:jpg,jpeg,png,webp'],
                'latitude' => ['nullable', 'numeric'],
                'longitude' => ['nullable', 'numeric'],
                'notes' => ['nullable', 'string'],
            ]);

            $selfiePath = $this->storeActionSelfie($request, $delivery, 'departure');
            $now = Carbon::now();
            $updateData = [
                'status' => Delivery::STATUS_IN_TRANSIT,
                'notes' => ($delivery->notes ? $delivery->notes . "\n" : '') . 'ចាកចេញពីសាខា Selfie: ' . $selfiePath,
            ];

            $departedFrom = $delivery->destinationBranch()->value('name')
                ?? $delivery->destination_address
                ?? 'សាខាបច្ចុប្បន្ន';
            $nextBranchId = $validated['destination_branch_id'] ?? $delivery->branch_id;
            $nextBranch = $nextBranchId
                ? Branch::withoutGlobalScope('branch')->find($nextBranchId)
                : null;

            if ($delivery->delivery_type === Delivery::TYPE_BRANCH && !$nextBranch) {
                return response()->json([
                    'status' => false,
                    'message' => 'រកមិនឃើញសាខាបន្ទាប់ ឬសាខាដើមសម្រាប់ទៅដល់ទេ។',
                    'status_code' => 422,
                ], 422);
            }

            if ($delivery->delivery_type === Delivery::TYPE_BRANCH && $nextBranch) {
                $updateData['destination_branch_id'] = $nextBranch->id;
                $updateData['customer_name'] = 'សាខា៖ ' . $nextBranch->name;
                $updateData['destination_address'] = $nextBranch->address ?? $nextBranch->name;
                $updateData['customer_phone'] = $nextBranch->phone ?? '';
                $updateData['destination_latitude'] = $nextBranch->branch_location_latitude;
                $updateData['destination_longitude'] = $nextBranch->branch_location_longitude;

                $routeNote = 'ចាកចេញពីសាខា៖ ' . $departedFrom
                    . ' ទៅកាន់សាខា៖ ' . $nextBranch->name
                    . ' Selfie: ' . $selfiePath;
                if (!empty($validated['notes'])) {
                    $routeNote .= ' (' . $validated['notes'] . ')';
                }
                $updateData['notes'] = ($delivery->notes ? $delivery->notes . "\n" : '') . $routeNote;
            }

            if (isset($validated['latitude']) && isset($validated['longitude'])) {
                $updateData['current_latitude'] = (float) $validated['latitude'];
                $updateData['current_longitude'] = (float) $validated['longitude'];
                $updateData['last_ping_at'] = $now;
            }

            if (!empty($validated['notes'])) {
                if (isset($updateData['notes'])) {
                    $updateData['notes'] .= ' (' . $validated['notes'] . ')';
                } else {
                    $updateData['notes'] = ($delivery->notes ? $delivery->notes . "\n" : '') . 'ចាកចេញពីសាខា៖ ' . $validated['notes'];
                }
            }

            $delivery->update($updateData);

            Cache::put("delivery_loc_{$delivery->id}", [
                'lat' => $delivery->current_latitude,
                'lng' => $delivery->current_longitude,
                'heading' => $delivery->heading,
                'speed' => 0.0,
                'status' => Delivery::STATUS_IN_TRANSIT,
                'updated_at' => $now->toIso8601String(),
            ], 86400);

            TelegramNotificationHub::notifyDeliveryUpdate($delivery, 'departed', $selfiePath);

            $delivery->load(['user:id,name,phone,avatar', 'branch:id,name', 'destinationBranch:id,name']);

            return response()->json([
                'status' => true,
                'message' => 'បានចាកចេញពីសាខាដើម្បីធ្វើដំណើរត្រឡប់មកវិញ (Departed branch)',
                'status_code' => 200,
                'data' => $delivery,
            ]);
        } catch (Exception $e) {
            return AppHelper::sendErrorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Cancel delivery
     */
    public function cancel(Request $request, $id): JsonResponse
    {
        try {
            $user = $request->user();
            $delivery = Delivery::where('id', $id)
                ->where('user_id', $user->id)
                ->firstOrFail();

            $delivery->update([
                'status' => Delivery::STATUS_CANCELLED,
                'completed_at' => Carbon::now(),
                'internal_tracking_active' => false,
                'internal_tracking_status' => 'cancelled',
                'internal_tracking_ended_at' => Carbon::now(),
                'notes' => $request->input('notes', $delivery->notes),
            ]);

            Cache::forget("delivery_loc_{$delivery->id}");

            TelegramNotificationHub::notifyDeliveryUpdate($delivery, 'cancelled');

            return response()->json([
                'status' => true,
                'message' => 'ការដឹកជញ្ជូនត្រូវបានបោះបង់ (Delivery cancelled)',
                'status_code' => 200,
                'data' => $delivery,
            ]);
        } catch (Exception $e) {
            return AppHelper::sendErrorResponse($e->getMessage(), 500);
        }
    }

    /** Active internal driver routes. Any authenticated employee can view current routes. */
    public function activeInternalTracking(Request $request): JsonResponse
    {
        $routes = $this->activeInternalTrackingPayload($request);

        return response()->json([
            'status' => true,
            'message' => 'Active employee tracking routes',
            'status_code' => 200,
            'data' => $routes,
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /**
     * Shared payload for the JSON endpoint and the SSE stream.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeInternalTrackingPayload(Request $request): array
    {
        return Delivery::with(['user:id,name', 'branch:id,name', 'internalTrackingNextBranch:id,name'])
            ->where('internal_tracking_active', true)
            ->orderByDesc('last_ping_at')
            ->get()
            ->map(function (Delivery $delivery) use ($request) {
                $ageSeconds = $delivery->last_ping_at
                    ? $delivery->last_ping_at->diffInSeconds(Carbon::now())
                    : null;
                $trackingStatus = $delivery->internal_tracking_status ?: 'delivering';
                $statusLabel = match ($trackingStatus) {
                    'handover_complete' => 'បានប្រគល់អីវ៉ាន់រួច — ជ្រើសទិសដៅបន្ទាប់',
                    'to_branch' => 'កំពុងធ្វើដំណើរទៅសាខា ' . ($delivery->internalTrackingNextBranch?->name ?? ''),
                    'returning' => 'កំពុងត្រឡប់ទៅសាខាដើម',
                    default => $delivery->status_label,
                };
                return [
                    'delivery_id' => $delivery->id,
                    'driver_id' => $delivery->user_id,
                    'driver_name' => $delivery->user?->name ?? 'បុគ្គលិក',
                    'origin_branch' => $delivery->branch?->name,
                    'tracking_code' => $delivery->tracking_code,
                    'delivery_type' => $delivery->delivery_type,
                    'status' => $trackingStatus,
                    'status_label' => $statusLabel,
                    'next_branch_name' => $delivery->internalTrackingNextBranch?->name,
                    'latitude' => $delivery->current_latitude,
                    'longitude' => $delivery->current_longitude,
                    'heading' => $delivery->heading,
                    'speed' => $delivery->speed,
                    'last_ping_at' => $delivery->last_ping_at?->toIso8601String(),
                    'location_is_stale' => $ageSeconds === null || $ageSeconds > 120,
                    'started_at' => $delivery->internal_tracking_started_at?->toIso8601String(),
                    'is_mine' => (int) $delivery->user_id === (int) $request->user()->id,
                ];
            })
            ->values()
            ->toArray();
    }

    /** End only the authenticated driver's own internal tracking route. */
    public function stopInternalTracking(Request $request, $id): JsonResponse
    {
        $delivery = Delivery::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->where('internal_tracking_active', true)
            ->firstOrFail();
        $request->validate([
            'completion_selfie' => ['required', 'image', 'max:10240', 'mimes:jpg,jpeg,png,webp'],
        ]);
        $selfiePath = $this->storeInternalTrackingSelfie($request, $delivery, 'route_complete');
        $now = Carbon::now();
        $delivery->update([
            'internal_tracking_active' => false,
            'internal_tracking_status' => 'completed',
            'internal_tracking_next_branch_id' => null,
            'internal_tracking_ended_at' => $now,
            'notes' => ($delivery->notes ? $delivery->notes . "\n" : '')
                . 'បញ្ចប់ដំណើរត្រឡប់ Selfie: ' . $selfiePath,
        ]);
        Cache::forget("delivery_loc_{$delivery->id}");

        TelegramNotificationHub::notifyDeliveryUpdate($delivery, 'route_complete', $selfiePath);

        return response()->json([
            'status' => true,
            'message' => 'ការតាមដានដំណើរត្រូវបានបញ្ចប់',
            'status_code' => 200,
        ]);
    }

    /** Change the internal post-delivery route without exposing it on the customer link. */
    public function updateInternalTrackingRoute(Request $request, $id): JsonResponse
    {
        $delivery = Delivery::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->where('internal_tracking_active', true)
            ->firstOrFail();
        $validated = $request->validate([
            'action' => ['required', 'in:depart_branch,return_to_origin'],
            'destination_branch_id' => ['required_if:action,depart_branch', 'nullable', 'integer', 'exists:branches,id'],
            'action_selfie' => ['required', 'image', 'max:10240', 'mimes:jpg,jpeg,png,webp'],
        ]);

        $nextBranchId = $validated['action'] === 'depart_branch'
            ? (int) $validated['destination_branch_id']
            : (int) $delivery->branch_id;
        if (!$nextBranchId) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញសាខាគោលដៅសម្រាប់ដំណើរនេះទេ។',
                'status_code' => 422,
            ], 422);
        }

        $targetBranch = Branch::withoutGlobalScope('branch')->findOrFail($nextBranchId);
        $selfiePath = $this->storeInternalTrackingSelfie($request, $delivery, $validated['action']);
        $status = $validated['action'] === 'depart_branch' ? 'to_branch' : 'returning';
        $actionText = $status === 'to_branch'
            ? 'ចេញបន្តទៅសាខា៖ ' . $targetBranch->name
            : 'ចេញត្រឡប់ទៅសាខាដើម៖ ' . $targetBranch->name;
        $delivery->update([
            'internal_tracking_status' => $status,
            'internal_tracking_next_branch_id' => $targetBranch->id,
            'notes' => ($delivery->notes ? $delivery->notes . "\n" : '')
                . $actionText . ' Selfie: ' . $selfiePath,
        ]);

        TelegramNotificationHub::notifyDeliveryUpdate($delivery, $validated['action'], $selfiePath, $targetBranch->name);

        return response()->json([
            'status' => true,
            'message' => 'បានកត់ត្រាទិសដៅបន្ត',
            'status_code' => 200,
        ]);
    }

    /** Return active branches for employee post-delivery route selection. */
    public function internalBranches(): JsonResponse
    {
        $branches = Branch::withoutGlobalScope('branch')
            ->where('is_active', 1)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();
        return response()->json([
            'status' => true,
            'message' => 'Active branches',
            'status_code' => 200,
            'data' => $branches,
        ]);
    }

    private function storeInternalTrackingSelfie(Request $request, Delivery $delivery, string $action): string
    {
        $field = $action === 'route_complete' ? 'completion_selfie' : 'action_selfie';
        $file = $request->file($field);
        $directory = public_path(self::ACTION_SELFIE_UPLOAD_PATH);
        if (!File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true, true);
        }
        $name = Str::uuid() . '_' . $delivery->id . '_' . $action;
        $filename = $name . '.jpg';
        try {
            Image::make($file->getPathname())
                ->orientate()
                ->resize(1600, 1600, function ($constraint) {
                    $constraint->aspectRatio();
                    $constraint->upsize();
                })
                ->save($directory . $filename, 85, 'jpg');
        } catch (NotReadableException|NotSupportedException) {
            $filename = $name . '.' . $file->extension();
            $file->move($directory, $filename);
        }

        return self::ACTION_SELFIE_UPLOAD_PATH . $filename;
    }

    /**
     * Public real-time tracking data for customer web view (no authentication required)
     */
    public function publicTrack($token): JsonResponse
    {
        try {
            $delivery = Delivery::with(['user:id,name,phone,avatar', 'branch:id,name', 'destinationBranch:id,name'])
                ->where('tracking_token', $token)
                ->first();

            if (!$delivery) {
                return response()->json([
                    'status' => false,
                    'message' => 'រកមិនឃើញទិន្នន័យនៃការដឹកជញ្ជូននេះឡើយ (Tracking link not found)',
                    'status_code' => 404,
                ], 404);
            }

            // Check cached real-time coordinates
            $cached = Cache::get("delivery_loc_{$delivery->id}");
            $currentLat = $cached['lat'] ?? $delivery->current_latitude;
            $currentLng = $cached['lng'] ?? $delivery->current_longitude;
            $heading = $cached['heading'] ?? $delivery->heading;
            $speed = $cached['speed'] ?? $delivery->speed;
            $lastPing = $cached['updated_at'] ?? ($delivery->last_ping_at ? $delivery->last_ping_at->toIso8601String() : null);
            $publicLocationAvailable = $delivery->is_active
                && !in_array($delivery->status, [Delivery::STATUS_DELIVERED, Delivery::STATUS_CANCELLED], true);

            return response()->json([
                'status' => true,
                'message' => 'Live tracking data',
                'status_code' => 200,
                'data' => [
                    'tracking_code' => $delivery->tracking_code,
                    'invoice_number' => $delivery->invoice_number,
                    'delivery_type' => $delivery->delivery_type,
                    'destination_branch_name' => $delivery->destinationBranch?->name,
                    'customer_name' => $delivery->customer_name,
                    'destination_address' => $delivery->destination_address,
                    'destination_latitude' => $delivery->destination_latitude,
                    'destination_longitude' => $delivery->destination_longitude,
                    'origin_address' => $delivery->origin_address ?? ($delivery->branch?->name ?? 'KNEAYERNG Store'),
                    'origin_latitude' => $delivery->origin_latitude,
                    'origin_longitude' => $delivery->origin_longitude,
                    'current_latitude' => $publicLocationAvailable ? $currentLat : null,
                    'current_longitude' => $publicLocationAvailable ? $currentLng : null,
                    'heading' => $publicLocationAvailable ? $heading : null,
                    'speed' => $publicLocationAvailable ? $speed : null,
                    'last_ping_at' => $publicLocationAvailable ? $lastPing : null,
                    'delivery_status' => $delivery->status,
                    'status_label' => $delivery->status_label,
                    'is_active' => $delivery->is_active,
                    'started_at' => $delivery->started_at ? $delivery->started_at->toIso8601String() : null,
                    'completed_at' => $delivery->completed_at ? $delivery->completed_at->toIso8601String() : null,
                    'formatted_duration' => $delivery->formatted_duration,
                    'driver_selfie_url' => $delivery->driver_selfie_url,
                    'product_photo_urls' => $delivery->product_photo_urls,
                    'proof_photo_url' => $delivery->proof_photo_url,
                    'driver' => [
                        'name' => $delivery->user?->name ?? 'អ្នកដឹកជញ្ជូន (Driver)',
                        'phone' => $delivery->user?->phone,
                        'avatar' => $delivery->driver_selfie_url ?? $delivery->user?->avatar_url,
                    ],
                ],
            ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
                ->header('Pragma', 'no-cache');
        } catch (Exception $e) {
            return AppHelper::sendErrorResponse($e->getMessage(), 500);
        }
    }

    /** Save a required selfie for an individual branch route action. */
    private function storeActionSelfie(Request $request, Delivery $delivery, string $action): string
    {
        $file = $request->file($action === 'arrival' ? 'arrival_selfie' : 'departure_selfie');
        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $directory = public_path(self::ACTION_SELFIE_UPLOAD_PATH);
        if (!File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true, true);
        }
        $filename = Str::uuid() . '_' . $delivery->id . '_' . $action . '.' . $extension;
        $file->move($directory, $filename);
        return self::ACTION_SELFIE_UPLOAD_PATH . $filename;
    }

}
