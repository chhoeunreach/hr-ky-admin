<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Delivery;
use App\Models\DeliveryCommission;
use App\Models\DeliveryCommissionRule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class DeliveryAdminController extends Controller
{
    /**
     * Display delivery dashboard & directory
     */
    public function index(Request $request)
    {
        $filters = $this->validatedListFilters($request);

        $query = Delivery::with(['user:id,name,phone,avatar', 'branch:id,name', 'destinationBranch:id,name']);
        $this->applyListFilters($query, $filters);

        // Trip counts for the current filter (toolbar summary)
        $tripStats = (clone $query)->toBase()->reorder()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as delivered", [Delivery::STATUS_DELIVERED])
            ->selectRaw("SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled", [Delivery::STATUS_CANCELLED])
            ->selectRaw("SUM(CASE WHEN status IN (?, ?, ?) THEN 1 ELSE 0 END) as active", [Delivery::STATUS_PENDING, Delivery::STATUS_IN_TRANSIT, Delivery::STATUS_ARRIVED])
            ->selectRaw('COUNT(DISTINCT user_id) as drivers')
            ->first();

        // KPIs calculation
        $summary = $this->todayKpis();
        $summary['pending'] = Delivery::where('status', Delivery::STATUS_PENDING)->count();

        $perPage = ($filters['per_page'] ?? '25') === 'all' ? 1000 : (int) ($filters['per_page'] ?? 25);
        $rows = $query->latest('id')->paginate($perPage)->withQueryString();

        // Enforce cached latest positions for active deliveries
        foreach ($rows as $row) {
            if ($row->is_active) {
                $cached = Cache::get("delivery_loc_{$row->id}");
                if ($cached) {
                    $row->current_latitude = $cached['lat'] ?? $row->current_latitude;
                    $row->current_longitude = $cached['lng'] ?? $row->current_longitude;
                    $row->heading = $cached['heading'] ?? $row->heading;
                    $row->speed = $cached['speed'] ?? $row->speed;
                }
            }
        }

        // Active Fleet for Live Map
        $activeFleet = Delivery::with(['user:id,name,phone,avatar', 'branch:id,name'])
            ->whereIn('status', [Delivery::STATUS_IN_TRANSIT, Delivery::STATUS_ARRIVED])
            ->latest('last_ping_at')
            ->get()
            ->map(function ($d) {
                $cached = Cache::get("delivery_loc_{$d->id}");
                if ($cached) {
                    $d->current_latitude = $cached['lat'] ?? $d->current_latitude;
                    $d->current_longitude = $cached['lng'] ?? $d->current_longitude;
                    $d->heading = $cached['heading'] ?? $d->heading;
                    $d->speed = $cached['speed'] ?? $d->speed;
                }
                return $d;
            });

        // Dropdowns for filtering and dispatching
        $drivers = User::where('is_active', true)
            ->select('id', 'name', 'phone', 'branch_id')
            ->orderBy('name')
            ->get();

        $branches = Branch::select('id', 'name')->orderBy('name')->get();

        return view('admin.deliveries.index', compact(
            'rows',
            'summary',
            'filters',
            'drivers',
            'branches',
            'activeFleet',
            'tripStats'
        ));
    }

    /**
     * Export the filtered deliveries as CSV (opens in Excel).
     * group: list = one row per delivery; driver/branch/day = trip counts per group.
     */
    public function export(Request $request)
    {
        $filters = $this->validatedListFilters($request);
        $group = $request->validate(['group' => 'nullable|in:list,driver,branch,day'])['group'] ?? 'list';

        $query = Delivery::query();
        $this->applyListFilters($query, $filters);

        $statusCounts = fn ($q) => $q
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN deliveries.status = ? THEN 1 ELSE 0 END) as delivered", [Delivery::STATUS_DELIVERED])
            ->selectRaw("SUM(CASE WHEN deliveries.status IN (?, ?, ?) THEN 1 ELSE 0 END) as active", [Delivery::STATUS_PENDING, Delivery::STATUS_IN_TRANSIT, Delivery::STATUS_ARRIVED])
            ->selectRaw("SUM(CASE WHEN deliveries.status = ? THEN 1 ELSE 0 END) as cancelled", [Delivery::STATUS_CANCELLED])
            ->selectRaw("SUM(CASE WHEN deliveries.delivery_type = ? THEN 1 ELSE 0 END) as customer_trips", [Delivery::TYPE_CUSTOMER])
            ->selectRaw("SUM(CASE WHEN deliveries.delivery_type = ? THEN 1 ELSE 0 END) as branch_trips", [Delivery::TYPE_BRANCH]);

        $countHeader = ['ចំនួនជើងសរុប', 'បានប្រគល់', 'កំពុងដំណើរការ', 'បានបោះបង់', 'ដឹកជូនភ្ញៀវ', 'ដឹកទៅសាខា'];
        $countCells = fn ($r) => [(int) $r->total, (int) $r->delivered, (int) $r->active, (int) $r->cancelled, (int) $r->customer_trips, (int) $r->branch_trips];

        switch ($group) {
            case 'driver':
                $header = array_merge(['អ្នកដឹក', 'លេខទូរស័ព្ទ'], $countHeader);
                $rows = $statusCounts($query->toBase()
                    ->leftJoin('users', 'users.id', '=', 'deliveries.user_id')
                    ->select('users.name', 'users.phone')
                    ->groupBy('deliveries.user_id', 'users.name', 'users.phone'))
                    ->orderByDesc('total')->get()
                    ->map(fn ($r) => array_merge([$r->name ?? '—', $r->phone ?? ''], $countCells($r)));
                break;
            case 'branch':
                $header = array_merge(['សាខា'], $countHeader);
                $rows = $statusCounts($query->toBase()
                    ->leftJoin('branches', 'branches.id', '=', 'deliveries.branch_id')
                    ->select('branches.name')
                    ->groupBy('deliveries.branch_id', 'branches.name'))
                    ->orderByDesc('total')->get()
                    ->map(fn ($r) => array_merge([$r->name ?? '—'], $countCells($r)));
                break;
            case 'day':
                $header = array_merge(['ថ្ងៃ'], $countHeader);
                $rows = $statusCounts($query->toBase()
                    ->selectRaw('DATE(deliveries.created_at) as day')
                    ->groupByRaw('DATE(deliveries.created_at)'))
                    ->orderBy('day')->get()
                    ->map(fn ($r) => array_merge([$r->day], $countCells($r)));
                break;
            default:
                $header = ['លេខកូដ', 'វិក្កយបត្រ', 'ប្រភេទ', 'ស្ថានភាព', 'អ្នកដឹក', 'សាខា', 'សាខាគោលដៅ', 'ភ្ញៀវ', 'ទូរស័ព្ទភ្ញៀវ', 'អាសយដ្ឋាន', 'ថ្ងៃបង្កើត', 'ចាប់ផ្ដើម', 'បញ្ចប់', 'រយៈពេល'];
                $rows = $query->with(['user:id,name', 'branch:id,name', 'destinationBranch:id,name'])
                    ->latest('id')->limit(20000)->get()
                    ->map(fn ($d) => [
                        $d->tracking_code ?? 'DEL-#' . $d->id,
                        $d->invoice_number,
                        $d->delivery_type === Delivery::TYPE_BRANCH ? 'ដឹកទៅសាខា' : 'ដឹកជូនភ្ញៀវ',
                        $d->status_label,
                        $d->user->name ?? '—',
                        $d->branch->name ?? '—',
                        $d->destinationBranch->name ?? '',
                        $d->customer_name,
                        $d->customer_phone,
                        $d->destination_address,
                        optional($d->created_at)->format('Y-m-d H:i'),
                        optional($d->started_at)->format('Y-m-d H:i'),
                        optional($d->completed_at)->format('Y-m-d H:i'),
                        $d->formatted_duration,
                    ]);
        }

        $filename = 'deliveries-' . $group . '-' . Carbon::now('Asia/Phnom_Penh')->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Khmer correctly
            fputcsv($out, $header);
            foreach ($rows as $row) {
                // Neutralise spreadsheet formulas in user-entered text
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, $row));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function validatedListFilters(Request $request): array
    {
        return $request->validate([
            'status' => 'nullable|string|in:all,active,pending,in_transit,arrived,delivered,cancelled',
            'date' => 'nullable|date_format:Y-m-d',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'driver_id' => 'nullable|integer',
            'branch_id' => 'nullable|integer',
            'delivery_type' => 'nullable|in:customer,branch',
            'search' => 'nullable|string|max:100',
            'per_page' => 'nullable|in:10,25,50,100,all',
        ]);
    }

    private function applyListFilters($query, array $filters): void
    {
        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            if ($filters['status'] === 'active') {
                $query->whereIn('deliveries.status', [Delivery::STATUS_PENDING, Delivery::STATUS_IN_TRANSIT, Delivery::STATUS_ARRIVED]);
            } else {
                $query->where('deliveries.status', $filters['status']);
            }
        }
        if (!empty($filters['date'])) {
            $query->whereDate('deliveries.created_at', $filters['date']);
        }
        if (!empty($filters['from'])) {
            $query->whereDate('deliveries.created_at', '>=', $filters['from']);
        }
        if (!empty($filters['to'])) {
            $query->whereDate('deliveries.created_at', '<=', $filters['to']);
        }
        if (!empty($filters['driver_id'])) {
            $query->where('deliveries.user_id', $filters['driver_id']);
        }
        if (!empty($filters['branch_id'])) {
            $query->where('deliveries.branch_id', $filters['branch_id']);
        }
        if (!empty($filters['delivery_type'])) {
            $query->where('deliveries.delivery_type', $filters['delivery_type']);
        }
        if (!empty($filters['search'])) {
            $term = $filters['search'];
            $query->where(function ($q) use ($term) {
                $q->where('deliveries.tracking_code', 'like', "%{$term}%")
                    ->orWhere('deliveries.invoice_number', 'like', "%{$term}%")
                    ->orWhere('deliveries.customer_name', 'like', "%{$term}%")
                    ->orWhere('deliveries.customer_phone', 'like', "%{$term}%")
                    ->orWhere('deliveries.destination_address', 'like', "%{$term}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$term}%"));
            });
        }
    }

    /** Commission rule configuration and driver settlement report. */
    public function commissions(Request $request)
    {
        $filters = $request->validate([
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'driver_id' => 'nullable|integer|exists:users,id',
        ]);
        $rules = DeliveryCommissionRule::orderByDesc('active')->orderByDesc('effective_from')->get();
        $drivers = User::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $branches = Branch::orderBy('name')->get(['id', 'name']);
        $query = DeliveryCommission::with(['user:id,name', 'delivery:id,tracking_code,completed_at'])
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when($filters['driver_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v));
        $summary = (clone $query)->selectRaw("COUNT(*) as delivery_count, COALESCE(SUM(distance_km),0) as distance_total, COALESCE(SUM(amount + adjustment_amount),0) as commission_total, COALESCE(SUM(CASE WHEN status='paid' THEN amount + adjustment_amount ELSE 0 END),0) as paid_total")->first();
        $summary->customer_delivery_count = (clone $query)->whereHas('delivery', fn ($q) => $q->where('delivery_type', Delivery::TYPE_CUSTOMER))->count();
        $summary->branch_delivery_count = (clone $query)->whereHas('delivery', fn ($q) => $q->where('delivery_type', Delivery::TYPE_BRANCH))->count();
        $entries = $query->latest()->paginate(25)->withQueryString();
        return view('admin.deliveries.commissions', compact('rules', 'drivers', 'branches', 'entries', 'filters', 'summary'));
    }

    public function storeCommissionRule(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150', 'calculation_method' => 'required|in:per_delivery,per_km,both',
            'amount_per_delivery' => 'required|numeric|min:0', 'amount_per_km' => 'required|numeric|min:0',
            'user_id' => 'nullable|exists:users,id', 'branch_id' => 'nullable|exists:branches,id',
            'delivery_type' => 'nullable|in:customer,branch', 'effective_from' => 'required|date',
            'effective_to' => 'nullable|date|after_or_equal:effective_from',
        ]);
        $data['active'] = $request->boolean('active');
        DeliveryCommissionRule::create($data);
        return back()->with('success', 'បានរក្សាទុកច្បាប់កម្រៃជើងសារ។');
    }

    public function updateCommissionStatus(Request $request, DeliveryCommission $commission)
    {
        $data = $request->validate(['action' => 'required|in:approve,pay,adjust', 'payment_reference' => 'nullable|string|max:100', 'adjustment_amount' => 'nullable|numeric', 'adjustment_reason' => 'required_if:action,adjust|nullable|string|max:1000']);
        if ($data['action'] === 'approve' && $commission->status === 'pending') {
            $commission->update(['status' => 'approved', 'approved_by' => auth()->id(), 'approved_at' => now()]);
        } elseif ($data['action'] === 'pay' && $commission->status === 'approved') {
            $commission->update(['status' => 'paid', 'paid_at' => now(), 'payment_reference' => $data['payment_reference'] ?? null]);
        } elseif ($data['action'] === 'adjust' && $commission->status !== 'paid') {
            $commission->update(['adjustment_amount' => $data['adjustment_amount'] ?? 0, 'adjustment_reason' => $data['adjustment_reason']]);
        }
        return back()->with('success', 'បានធ្វើបច្ចុប្បន្នភាពកម្រៃជើងសារ។');
    }

    public function toggleCommissionRule(DeliveryCommissionRule $rule)
    {
        $rule->update(['active' => !$rule->active]);
        return back()->with('success', 'បានកែប្រែស្ថានភាពច្បាប់អត្រា។');
    }

    /**
     * Return live locations JSON of active drivers for fleet map polling
     */
    public function liveLocations(): JsonResponse
    {
        $deliveries = Delivery::with(['user:id,name,phone,avatar', 'branch:id,name'])
            ->whereIn('status', [Delivery::STATUS_IN_TRANSIT, Delivery::STATUS_ARRIVED])
            ->latest('last_ping_at')
            ->get()
            ->map(function ($d) {
                $cached = Cache::get("delivery_loc_{$d->id}");
                $lat = $cached['lat'] ?? $d->current_latitude;
                $lng = $cached['lng'] ?? $d->current_longitude;
                $heading = $cached['heading'] ?? $d->heading;
                $speed = $cached['speed'] ?? $d->speed;

                return [
                    'id' => $d->id,
                    'tracking_code' => $d->tracking_code,
                    'invoice_number' => $d->invoice_number,
                    'status' => $d->status,
                    'status_label' => $d->status_label,
                    'driver_name' => $d->user->name ?? 'Unknown',
                    'driver_phone' => $d->user->phone ?? '—',
                    'driver_avatar' => $d->user->avatar ?? null,
                    'customer_name' => $d->customer_name,
                    'customer_phone' => $d->customer_phone,
                    'destination_address' => $d->destination_address,
                    'current_latitude' => $lat,
                    'current_longitude' => $lng,
                    'heading' => $heading,
                    'speed' => $speed,
                    'destination_latitude' => $d->destination_latitude,
                    'destination_longitude' => $d->destination_longitude,
                    'origin_latitude' => $d->origin_latitude,
                    'origin_longitude' => $d->origin_longitude,
                    'last_ping_formatted' => $d->last_ping_at ? $d->last_ping_at->diffForHumans() : '—',
                    'tracking_url' => $d->tracking_url,
                ];
            });

        return response()->json([
            'status' => true,
            'count' => $deliveries->count(),
            'deliveries' => $deliveries,
            'kpi' => $this->todayKpis(),
        ]);
    }

    /**
     * Today's delivery KPIs (shared by index view & live map polling)
     */
    private function todayKpis(): array
    {
        $today = Carbon::now('Asia/Phnom_Penh')->toDateString();

        return [
            'total_today' => Delivery::whereDate('created_at', $today)->count(),
            'in_transit' => Delivery::where('status', Delivery::STATUS_IN_TRANSIT)->count(),
            'delivered_today' => Delivery::where('status', Delivery::STATUS_DELIVERED)->whereDate('completed_at', $today)->count(),
            'active_drivers' => Delivery::whereIn('status', [Delivery::STATUS_IN_TRANSIT, Delivery::STATUS_ARRIVED])
                ->distinct('user_id')
                ->count('user_id'),
        ];
    }

    /**
     * Dispatch new delivery
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'branch_id' => 'nullable|exists:branches,id',
            'destination_branch_id' => 'nullable|exists:branches,id',
            'delivery_type' => 'required|in:customer,branch',
            'invoice_number' => 'nullable|string|max:100',
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'required|string|max:50',
            'destination_address' => 'nullable|string|max:500',
            'destination_latitude' => 'nullable|numeric|between:-90,90',
            'destination_longitude' => 'nullable|numeric|between:-180,180',
            'origin_address' => 'nullable|string|max:500',
            'origin_latitude' => 'nullable|numeric|between:-90,90',
            'origin_longitude' => 'nullable|numeric|between:-180,180',
            'notes' => 'nullable|string|max:2000',
        ]);

        $token = Str::random(32);
        $code = 'DEL-' . date('ymd') . '-' . strtoupper(Str::random(4));

        $delivery = Delivery::create([
            'user_id' => $validated['user_id'],
            'branch_id' => $validated['branch_id'] ?? null,
            'destination_branch_id' => $validated['destination_branch_id'] ?? null,
            'delivery_type' => $validated['delivery_type'],
            'tracking_token' => $token,
            'tracking_code' => $code,
            'invoice_number' => $validated['invoice_number'] ?? null,
            'customer_name' => $validated['customer_name'],
            'customer_phone' => $validated['customer_phone'],
            'destination_address' => $validated['destination_address'] ?? null,
            'destination_latitude' => $validated['destination_latitude'] ?? null,
            'destination_longitude' => $validated['destination_longitude'] ?? null,
            'origin_address' => $validated['origin_address'] ?? null,
            'origin_latitude' => $validated['origin_latitude'] ?? null,
            'origin_longitude' => $validated['origin_longitude'] ?? null,
            'status' => Delivery::STATUS_PENDING,
            'notes' => $validated['notes'] ?? null,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'status' => true,
                'message' => 'Delivery dispatched successfully',
                'delivery' => $delivery,
            ]);
        }

        return redirect()->route('admin.deliveries.index')
            ->with('success', 'ការចាត់ចែងការដឹកជញ្ជូនថ្មីត្រូវបានបង្កើតជោគជ័យ (Delivery created: ' . $code . ')');
    }

    /**
     * Show details for modal popup
     */
    public function show(Delivery $delivery): JsonResponse
    {
        $delivery->load(['user:id,name,phone,avatar', 'branch:id,name', 'destinationBranch:id,name']);

        $cached = Cache::get("delivery_loc_{$delivery->id}");
        if ($cached) {
            $delivery->current_latitude = $cached['lat'] ?? $delivery->current_latitude;
            $delivery->current_longitude = $cached['lng'] ?? $delivery->current_longitude;
            $delivery->heading = $cached['heading'] ?? $delivery->heading;
            $delivery->speed = $cached['speed'] ?? $delivery->speed;
        }

        return response()->json([
            'status' => true,
            'delivery' => $delivery,
        ]);
    }

    /**
     * Update delivery status
     */
    public function updateStatus(Request $request, Delivery $delivery)
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,in_transit,arrived,delivered,cancelled',
            'notes' => 'nullable|string|max:1000',
        ]);

        $delivery->status = $validated['status'];
        if (!empty($validated['notes'])) {
            $delivery->notes = ($delivery->notes ? $delivery->notes . "\n" : '') . $validated['notes'];
        }

        if ($validated['status'] === Delivery::STATUS_IN_TRANSIT && !$delivery->started_at) {
            $delivery->started_at = Carbon::now();
        } elseif (in_array($validated['status'], [Delivery::STATUS_DELIVERED, Delivery::STATUS_CANCELLED])) {
            $delivery->completed_at = Carbon::now();
        }

        $delivery->save();

        if ($request->wantsJson()) {
            return response()->json([
                'status' => true,
                'message' => 'Status updated to ' . $delivery->status_label,
                'delivery' => $delivery,
            ]);
        }

        return redirect()->back()
            ->with('success', 'បានកែប្រែស្ថានភាពការដឹកជញ្ជូនទៅជា៖ ' . $delivery->status_label);
    }

    /**
     * Delete delivery record
     */
    public function destroy(Delivery $delivery)
    {
        $code = $delivery->tracking_code;
        $delivery->delete();

        return redirect()->route('admin.deliveries.index')
            ->with('success', "បានលុបការដឹកជញ្ជូន {$code} រួចរាល់។");
    }
}
