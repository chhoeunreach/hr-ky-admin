@extends('layouts.master')
@section('title', 'Attendance Popup Videos')
@section('nav-head', 'Attendance Popup Videos')
@section('action', 'List')

@section('styles')
<style>
.apv-hero{border-radius:16px;background:linear-gradient(120deg,#123b67,#0f766e);color:#fff;border:0;box-shadow:0 10px 26px rgba(18,59,103,.15)}
.apv-hero h3{color:#fff;font-weight:700;margin-bottom:.35rem}
.apv-hero p{color:rgba(255,255,255,.82);margin:0}
.apv-stat{display:block;background:#fff;border:1px solid #e6ecf2;border-radius:12px;padding:14px 16px;color:inherit;text-decoration:none;transition:all .15s ease}
.apv-stat:hover,.apv-stat.active{border-color:#0f766e;box-shadow:0 4px 14px rgba(15,118,110,.1);transform:translateY(-1px)}
.apv-stat-label{font-size:.76rem;color:#64748b;font-weight:600}
.apv-stat-val{font-size:1.45rem;font-weight:750;color:#0f172a;margin-top:4px}
.apv-card{border:1px solid #e6ecf2;border-radius:14px;overflow:hidden;box-shadow:0 4px 18px rgba(15,23,42,.04)}
.apv-badge{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;font-size:.75rem;font-weight:600;white-space:nowrap}
.apv-badge-early-in{background:#dcfce7;color:#15803d}
.apv-badge-late-in{background:#fee2e2;color:#b91c1c}
.apv-badge-early-out{background:#fef3c7;color:#b45309}
.apv-badge-late-out{background:#dbeafe;color:#1d4ed8}
.apv-status-on{background:#e7f7ef;color:#15803d}
.apv-status-off{background:#f1f5f9;color:#64748b}
</style>
@endsection

@section('main-content')
<div class="container-fluid">
    @include('admin.section.flash_message')

    <div class="card apv-hero mb-4">
        <div class="card-body p-4 d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <span class="badge bg-white text-dark mb-2">Smart Attendance Engagement</span>
                <h3>វីដេអូ Popup ពេលស្កែនវត្តមាន (Attendance Video Popups)</h3>
                <p>កំណត់លក្ខខណ្ឌនាទីដោយបត់បែន (មកលឿន, មកយឺត, ចេញមុន, ចេញក្រោយម៉ោង) និងរយៈពេលបង្ហាញវីដេអូក្រោយពេលស្កែន។</p>
            </div>
            <a href="{{ route('admin.attendance.popup-videos.create') }}" class="btn btn-light text-primary fw-semibold">
                <i data-feather="plus" class="me-1" style="width:16px;height:16px"></i> បង្កើត Rule ថ្មី
            </a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl-2">
            <a class="apv-stat {{ $triggerType === '' ? 'active' : '' }}" href="{{ route('admin.attendance.popup-videos.index') }}">
                <div class="apv-stat-label">ទាំងអស់ (All Rules)</div>
                <div class="apv-stat-val">{{ $counts['all'] ?? 0 }}</div>
            </a>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="apv-stat">
                <div class="apv-stat-label text-success">កំពុងដំណើរការ (Active)</div>
                <div class="apv-stat-val text-success">{{ $counts['active'] ?? 0 }}</div>
            </div>
        </div>
        @foreach($triggerTypes as $key => $label)
            <div class="col-6 col-md-4 col-xl-2">
                <a class="apv-stat {{ $triggerType === $key ? 'active' : '' }}" href="{{ route('admin.attendance.popup-videos.index', ['trigger_type' => $key]) }}">
                    <div class="apv-stat-label">{{ $label }}</div>
                    <div class="apv-stat-val">{{ $counts[$key] ?? 0 }}</div>
                </a>
            </div>
        @endforeach
    </div>

    <div class="card apv-card">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <form method="get" action="{{ route('admin.attendance.popup-videos.index') }}" class="d-flex gap-2 flex-wrap">
                <input type="hidden" name="trigger_type" value="{{ $triggerType }}">
                <input type="text" name="q" value="{{ $search }}" class="form-control" style="min-width:240px" placeholder="ស្វែងរកចំណងជើង ឬសារ...">
                <button class="btn btn-outline-primary" type="submit">ស្វែងរក</button>
                @if($search || $triggerType)
                    <a class="btn btn-light" href="{{ route('admin.attendance.popup-videos.index') }}">សម្អាត</a>
                @endif
            </form>
            <span class="text-muted small">សរុប {{ $items->total() }} Rules</span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>ចំណងជើង &amp; វីដេអូ</th>
                        <th>ប្រភេទ &amp; នាទី (Condition)</th>
                        <th>ការបង្ហាញក្រោយស្កែន</th>
                        <th>គោលដៅ (Audience)</th>
                        <th>ស្ថានភាព &amp; ស្ថិតិ</th>
                        <th class="text-end">សកម្មភាព</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        @php($badgeClass = match($item->trigger_type) {
                            'early_check_in' => 'apv-badge-early-in',
                            'late_check_in', 'issue_location_disabled', 'issue_out_of_geofence', 'issue_device_clock' => 'apv-badge-late-in',
                            'early_check_out', 'issue_gps_accuracy', 'issue_wifi_bssid', 'issue_selfie_camera', 'issue_general_error' => 'apv-badge-early-out',
                            default => 'apv-badge-late-out',
                        })
                        @php($resolvedUrl = $mediaUrlResolver->resolve($item->media_url))
                        @php($branchesLabel = collect($item->branch_ids ?? [])->map(fn ($id) => $branchNames[$id] ?? '#'.$id)->implode(', '))
                        @php($deptsLabel = collect($item->department_ids ?? [])->map(fn ($id) => $departmentNames[$id] ?? '#'.$id)->implode(', '))
                        @php($rolesLabel = collect($item->role_ids ?? [])->map(fn ($id) => $roleNames[$id] ?? '#'.$id)->implode(', '))
                        <tr>
                            <td>
                                <div class="fw-semibold text-dark">{{ $item->title }}</div>
                                @if($item->message)
                                    <div class="text-muted small text-truncate" style="max-width:260px">{{ $item->message }}</div>
                                @endif
                                <div class="mt-1 d-flex align-items-center gap-2 flex-wrap">
                                    <span class="badge bg-light text-dark border">{{ strtoupper($item->media_type) }}</span>
                                    <span class="text-muted small">Priority: <strong>{{ $item->priority }}</strong></span>
                                    @if($resolvedUrl)
                                        <a href="{{ $resolvedUrl }}" target="_blank" rel="noopener noreferrer" class="small text-decoration-none">មើលវីដេអូ ↗</a>
                                    @endif
                                </div>
                            </td>
                            <td>
                                <span class="apv-badge {{ $badgeClass }}">{{ $triggerTypes[$item->trigger_type] ?? $item->trigger_type }}</span>
                                <div class="mt-1 fw-semibold small text-dark">⏱ {{ $item->minuteRangeLabel() }}</div>
                            </td>
                            <td class="small">
                                @if($item->isIssueTrigger())
                                    <div><strong>ការបង្ហាញ៖</strong> ភ្ជាប់ជាមួយសារបញ្ហា (Guide)</div>
                                @else
                                    <div><strong>ពន្យារពេល៖</strong> {{ $item->delayLabel() }}</div>
                                    <div class="text-muted">{{ $frequencies[$item->display_frequency] ?? $item->display_frequency }}</div>
                                    <div class="text-muted">
                                        Skip: {{ $item->skip_after_seconds > 0 ? $item->skip_after_seconds . 's' : 'ភ្លាមៗ' }}
                                        · {{ $item->auto_close ? 'បិទស្វ័យប្រវត្តិពេលចប់' : 'បិទដោយដៃ' }}
                                    </div>
                                @endif
                            </td>
                            <td class="small text-muted" style="max-width:220px">
                                <div><strong>សាខា៖</strong> {{ $branchesLabel ?: 'គ្រប់សាខា' }}</div>
                                <div><strong>ផ្នែក៖</strong> {{ $deptsLabel ?: 'គ្រប់ផ្នែក' }}</div>
                                <div><strong>តួនាទី៖</strong> {{ $rolesLabel ?: 'គ្រប់តួនាទី' }}</div>
                            </td>
                            <td>
                                <span class="apv-badge {{ $item->is_active ? 'apv-status-on' : 'apv-status-off' }}">
                                    {{ $item->is_active ? '● កំពុងបើក (Active)' : '○ បានផ្អាក (Paused)' }}
                                </span>
                                <div class="text-muted small mt-1">លោតសរុប៖ <strong>{{ $item->logs_count ?? 0 }}</strong> ដង</div>
                                @if($item->starts_at || $item->ends_at)
                                    <div class="text-muted small">
                                        {{ $item->starts_at?->format('d/m H:i') ?? '∞' }} → {{ $item->ends_at?->format('d/m H:i') ?? '∞' }}
                                    </div>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <a href="{{ route('admin.attendance.popup-videos.edit', $item) }}" class="btn btn-sm btn-outline-primary" title="កែប្រែ">
                                        <i data-feather="edit-2" style="width:14px;height:14px"></i>
                                    </a>
                                    <form method="post" action="{{ route('admin.attendance.popup-videos.toggle', $item) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-{{ $item->is_active ? 'warning' : 'success' }}" title="{{ $item->is_active ? 'ផ្អាក' : 'បើកដំណើរការ' }}">
                                            <i data-feather="{{ $item->is_active ? 'pause' : 'play' }}" style="width:14px;height:14px"></i>
                                        </button>
                                    </form>
                                    <form method="post" action="{{ route('admin.attendance.popup-videos.destroy', $item) }}" onsubmit="return confirm('តើអ្នកពិតជាចង់លុប Rule នេះមែនទេ?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="លុប">
                                            <i data-feather="trash-2" style="width:14px;height:14px"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted">
                                មិនទាន់មាន Rule វីដេអូ Popup ទេ។ ចុច <strong>"បង្កើត Rule ថ្មី"</strong> ដើម្បីចាប់ផ្ដើម!
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($items->hasPages())
            <div class="card-footer bg-white">{{ $items->links() }}</div>
        @endif
    </div>
</div>
@endsection
