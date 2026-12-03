@extends('layouts.master')
@section('title', 'កម្រៃជើងសារដឹកជញ្ជូន')
@section('main-content')
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3>កម្រៃជើងសារដឹកជញ្ជូន</h3>
        <a class="btn btn-outline-secondary" href="{{ route('admin.deliveries.index') }}">ត្រឡប់ទៅការដឹកជញ្ជូន</a>
    </div>
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-2"><div class="card card-body"><small>ដឹកសរុប (សាខា + អតិថិជន)</small><strong>{{ number_format($summary->delivery_count) }}</strong></div></div>
        <div class="col-6 col-lg-2"><div class="card card-body"><small>ដឹកទៅអតិថិជន</small><strong>{{ number_format($summary->customer_delivery_count) }}</strong></div></div>
        <div class="col-6 col-lg-2"><div class="card card-body"><small>ដឹកទៅសាខា</small><strong>{{ number_format($summary->branch_delivery_count) }}</strong></div></div>
        <div class="col-6 col-lg-2"><div class="card card-body"><small>ចម្ងាយសរុប (គម.)</small><strong>{{ number_format($summary->distance_total, 2) }}</strong></div></div>
        <div class="col-6 col-lg-2"><div class="card card-body"><small>កម្រៃសរុប</small><strong>{{ number_format($summary->commission_total, 2) }}</strong></div></div>
        <div class="col-6 col-lg-2"><div class="card card-body"><small>បានបង់</small><strong>{{ number_format($summary->paid_total, 2) }}</strong></div></div>
    </div>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <div class="card mb-4"><div class="card-header d-flex justify-content-between"><strong>ច្បាប់អត្រាកម្រៃ និងប្រវត្តិ</strong></div>
        <div class="card-body">
            <form method="post" action="{{ route('admin.deliveries.commission-rules.store') }}" class="row g-2 align-items-end">@csrf
                <div class="col-md-2"><label class="form-label">ឈ្មោះអត្រា</label><input name="name" class="form-control" required></div>
                <div class="col-md-2"><label class="form-label">របៀបគិត</label><select name="calculation_method" class="form-select"><option value="per_delivery">តាមការដឹក</option><option value="per_km">តាមចម្ងាយ</option><option value="both">ទាំងពីរ</option></select></div>
                <div class="col-md-1"><label class="form-label">៛/ដឹក</label><input type="number" min="0" step="0.01" name="amount_per_delivery" value="0" class="form-control"></div>
                <div class="col-md-1"><label class="form-label">៛/គម.</label><input type="number" min="0" step="0.01" name="amount_per_km" value="0" class="form-control"></div>
                <div class="col-md-2"><label class="form-label">អ្នកដឹក (ទទេ=ទាំងអស់)</label><select name="user_id" class="form-select"><option value="">ទាំងអស់</option>@foreach($drivers as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
                <div class="col-md-2"><label class="form-label">សាខា</label><select name="branch_id" class="form-select"><option value="">ទាំងអស់</option>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
                <div class="col-md-1"><label class="form-label">ប្រភេទដឹក</label><select name="delivery_type" class="form-select"><option value="">ទាំងអស់</option><option value="customer">អតិថិជន</option><option value="branch">សាខា</option></select></div>
                <div class="col-md-1"><label class="form-label">ចាប់ពី</label><input type="date" name="effective_from" value="{{ now()->toDateString() }}" class="form-control" required></div>
                <div class="col-md-1"><label class="form-label">ដល់</label><input type="date" name="effective_to" class="form-control"></div>
                <div class="col-md-1"><label class="form-label">ប្រើ</label><input type="checkbox" name="active" value="1" checked class="form-check-input d-block"></div>
                <div class="col-md-1"><button class="btn btn-primary">បន្ថែម</button></div>
            </form>
            <div class="table-responsive mt-3"><table class="table table-sm"><thead><tr><th>ឈ្មោះ</th><th>របៀប</th><th>អត្រា/ដឹក</th><th>អត្រា/គម.</th><th>កំណត់តាម</th><th>មានសុពលភាព</th><th>ស្ថានភាព</th><th></th></tr></thead><tbody>
                @forelse($rules as $rule)<tr><td>{{ $rule->name }}</td><td>{{ $rule->calculation_method }}</td><td>{{ number_format($rule->amount_per_delivery,2) }}</td><td>{{ number_format($rule->amount_per_km,2) }}</td><td>{{ $rule->user_id ? ($drivers->firstWhere('id',$rule->user_id)->name ?? 'អ្នកដឹក') : 'ទាំងអស់' }} · {{ $rule->branch_id ? ($branches->firstWhere('id',$rule->branch_id)->name ?? 'សាខា') : 'គ្រប់សាខា' }} · {{ $rule->delivery_type ?? 'គ្រប់ប្រភេទ' }}</td><td>{{ $rule->effective_from->format('Y-m-d') }} – {{ $rule->effective_to?->format('Y-m-d') ?? 'មិនកំណត់' }}</td><td>{{ $rule->active ? 'សកម្ម' : 'បិទ' }}</td><td><form method="post" action="{{ route('admin.deliveries.commission-rules.toggle',$rule) }}">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $rule->active ? 'បិទ' : 'បើក' }}</button></form></td></tr>@empty<tr><td colspan="8" class="text-center">មិនទាន់មានច្បាប់អត្រា</td></tr>@endforelse
            </tbody></table></div>
        </div>
    </div>
    <div class="card"><div class="card-header"><strong>របាយការណ៍ និងការទូទាត់</strong></div><div class="card-body">
        <form class="row g-2 mb-3"> <div class="col-md-3"><label class="form-label">ពីថ្ងៃ</label><input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control"></div><div class="col-md-3"><label class="form-label">ដល់ថ្ងៃ</label><input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control"></div><div class="col-md-3"><label class="form-label">អ្នកដឹក</label><select name="driver_id" class="form-select"><option value="">ទាំងអស់</option>@foreach($drivers as $d)<option value="{{ $d->id }}" @selected(($filters['driver_id'] ?? '')==$d->id)>{{ $d->name }}</option>@endforeach</select></div><div class="col-md-2"><button class="btn btn-outline-primary">ស្វែងរក</button></div></form>
        <div class="table-responsive"><table class="table table-striped"><thead><tr><th>ថ្ងៃបញ្ចប់</th><th>អ្នកដឹក</th><th>កូដដឹក</th><th>ប្រភេទដឹក</th><th>ចម្ងាយ (គម.)</th><th>កម្រៃ</th><th>កែតម្រូវ</th><th>ស្ថានភាព</th><th>សកម្មភាព</th></tr></thead><tbody>
            @forelse($entries as $entry)<tr><td>{{ $entry->delivery?->completed_at?->format('Y-m-d') ?? '—' }}</td><td>{{ $entry->user->name ?? '—' }}</td><td>{{ $entry->delivery->tracking_code ?? '—' }}</td><td>{{ ($entry->delivery->delivery_type ?? '') === 'branch' ? 'ទៅសាខា' : 'ទៅអតិថិជន' }}</td><td>{{ number_format($entry->distance_km,3) }}</td><td>{{ number_format($entry->amount + $entry->adjustment_amount,2) }}</td><td>{{ $entry->adjustment_reason ?? '—' }}</td><td>{{ $entry->status }}</td><td><form class="d-flex gap-1" method="post" action="{{ route('admin.deliveries.commissions.status',$entry) }}">@csrf @if($entry->status==='pending')<input type="hidden" name="action" value="approve"><button class="btn btn-sm btn-outline-success">អនុម័ត</button>@elseif($entry->status==='approved')<input type="hidden" name="action" value="pay"><input name="payment_reference" class="form-control form-control-sm" placeholder="លេខយោង"><button class="btn btn-sm btn-success">បង់ប្រាក់</button>@endif</form><form class="d-flex gap-1 mt-1" method="post" action="{{ route('admin.deliveries.commissions.status',$entry) }}">@csrf<input type="hidden" name="action" value="adjust"><input type="number" step="0.01" name="adjustment_amount" value="{{ $entry->adjustment_amount }}" class="form-control form-control-sm"><input name="adjustment_reason" class="form-control form-control-sm" placeholder="មូលហេតុ" required><button class="btn btn-sm btn-outline-secondary">កែ</button></form></td></tr>@empty<tr><td colspan="9" class="text-center">មិនមានកំណត់ត្រាកម្រៃតាមលក្ខខណ្ឌនេះ</td></tr>@endforelse
        </tbody></table></div>{{ $entries->links() }}
    </div></div>
</div>
@endsection
