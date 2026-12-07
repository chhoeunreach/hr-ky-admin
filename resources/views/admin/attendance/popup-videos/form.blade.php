@extends('layouts.master')
@section('title', $item->exists ? 'Edit Attendance Popup Video' : 'Create Attendance Popup Video')
@section('nav-head', $item->exists ? 'កែប្រែ Popup Video វត្តមាន' : 'បង្កើត Popup Video វត្តមាន')
@section('action', 'Form')

@section('styles')
<style>
.apv-panel{background:#fff;border:1px solid #e6ecf2;border-radius:14px;padding:22px;margin-bottom:20px;box-shadow:0 3px 12px rgba(15,23,42,.03)}
.apv-panel-title{font-size:1.02rem;font-weight:700;color:#0f172a;margin-bottom:14px;padding-bottom:10px;border-bottom:1px solid #eef2f6}
.apv-trigger-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
@media(max-width:767px){.apv-trigger-grid{grid-template-columns:1fr}}
.apv-trigger-card{border:1.5px solid #e2e8f0;border-radius:12px;padding:12px 14px;cursor:pointer;transition:all .15s ease;display:flex;align-items:flex-start;gap:10px}
.apv-trigger-card:hover{border-color:#0f766e}
.apv-trigger-card.selected{border-color:#0f766e;background:#f0fdfa}
.apv-presets{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
</style>
@endsection

@section('main-content')
@php
    $delaySeconds = (int) old('delay_value', $item->delay_seconds ?? 0);
    $defaultDelayUnit = old('delay_unit');
    $defaultDelayValue = old('delay_value');
    if ($defaultDelayUnit === null) {
        if ($delaySeconds > 0 && $delaySeconds % 60 === 0) {
            $defaultDelayUnit = 'minutes';
            $defaultDelayValue = (int) ($delaySeconds / 60);
        } else {
            $defaultDelayUnit = 'seconds';
            $defaultDelayValue = $delaySeconds;
        }
    }
    $selectedTrigger = old('trigger_type', $item->trigger_type ?? 'late_check_in');
    $selectedMediaType = old('media_type', $item->media_type ?? 'video');
    $selectedBranches = array_map('intval', (array) old('branch_ids', $item->branch_ids ?? []));
    $selectedDepartments = array_map('intval', (array) old('department_ids', $item->department_ids ?? []));
    $selectedRoles = array_map('intval', (array) old('role_ids', $item->role_ids ?? []));
@endphp

<div class="container-fluid">
    @include('admin.section.flash_message')

    <div class="d-flex justify-content-between align-items-center mb-3">
        <a href="{{ route('admin.attendance.popup-videos.index') }}" class="btn btn-outline-secondary btn-sm">
            ← ត្រឡប់ទៅបញ្ជី Rules
        </a>
    </div>

    <form method="post" enctype="multipart/form-data"
          action="{{ $item->exists ? route('admin.attendance.popup-videos.update', $item) : route('admin.attendance.popup-videos.store') }}">
        @csrf
        @if($item->exists)
            @method('PUT')
        @endif

        <div class="row">
            <div class="col-lg-8">
                {{-- 1. Trigger & Minute Rules --}}
                <div class="apv-panel">
                    <h5 class="apv-panel-title">១. លក្ខខណ្ឌពេលវេលាស្កែនវត្តមាន (Trigger &amp; Flexible Minutes)</h5>

                    <label class="form-label fw-semibold">១.ក. ពេលស្កែនវត្តមាន (Scan Timing) <span class="text-danger">*</span></label>
                    <div class="apv-trigger-grid mb-3">
                        @foreach($scanTriggerTypes as $key => $label)
                            @php($hint = match($key) {
                                'early_check_in' => 'ស្កែនចូលមុនម៉ោងការងារ (opening_time)',
                                'late_check_in' => 'ស្កែនចូលយឺតក្រោយម៉ោងការងារ (opening_time)',
                                'early_check_out' => 'ស្កែនចេញមុនម៉ោងចេញការងារ (closing_time)',
                                default => 'ស្កែនចេញក្រោយម៉ោងចេញការងារ (closing_time)',
                            })
                            <label class="apv-trigger-card {{ $selectedTrigger === $key ? 'selected' : '' }}">
                                <input type="radio" name="trigger_type" value="{{ $key }}" data-is-issue="0" class="form-check-input mt-1"
                                       @checked($selectedTrigger === $key) required>
                                <div>
                                    <div class="fw-bold text-dark">{{ $label }}</div>
                                    <div class="text-muted small">{{ $hint }}</div>
                                </div>
                            </label>
                        @endforeach
                    </div>

                    <label class="form-label fw-semibold mt-2">១.ខ. ឬ វីដេអូណែនាំពេលជួបបញ្ហា (Error / Troubleshooting Guide)</label>
                    <div class="apv-trigger-grid mb-3">
                        @foreach($issueTriggerTypes as $key => $label)
                            @php($hint = match($key) {
                                'issue_location_disabled' => 'បង្ហាញពេលទូរស័ព្ទបិទទីតាំង (GPS Off) ឬមិនទាន់អនុញ្ញាត Location Always',
                                'issue_out_of_geofence' => 'បង្ហាញពេលបុគ្គលិកនៅក្រៅរង្វង់អនុញ្ញាត (Out of Geofence)',
                                'issue_gps_accuracy' => 'បង្ហាញពេលសេវា GPS ខ្សោយ ឬរកឃើញ Fake GPS',
                                'issue_device_clock' => 'បង្ហាញពេលម៉ោងលើទូរស័ព្ទមិនត្រូវនឹងម៉ោង Server (Automatic Date & Time)',
                                'issue_wifi_bssid' => 'បង្ហាញពេលមិនបានភ្ជាប់ Wi-Fi សាខា ឬ Router BSSID មិនត្រឹមត្រូវ',
                                'issue_selfie_camera' => 'បង្ហាញពេលតម្រូវឱ្យថត Selfie ឬកាមេរ៉ាគ្មាន Permission',
                                default => 'បង្ហាញពេលមានបញ្ហា Requirement ផ្សេងៗទូទៅ',
                            })
                            <label class="apv-trigger-card {{ $selectedTrigger === $key ? 'selected' : '' }}">
                                <input type="radio" name="trigger_type" value="{{ $key }}" data-is-issue="1" class="form-check-input mt-1"
                                       @checked($selectedTrigger === $key) required>
                                <div>
                                    <div class="fw-bold text-dark">{{ $label }}</div>
                                    <div class="text-muted small">{{ $hint }}</div>
                                </div>
                            </label>
                        @endforeach
                    </div>
                    @error('trigger_type')<div class="text-danger small mb-2">{{ $message }}</div>@enderror

                    <div id="minute-rules-wrap" @class(['d-none' => str_starts_with($selectedTrigger, 'issue_')])>

                    <div class="row g-3 mt-1">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold" for="min_minutes">ចាប់ពីនាទីទី (Min Minutes) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number" min="0" max="1440" class="form-control @error('min_minutes') is-invalid @enderror"
                                       id="min_minutes" name="min_minutes" value="{{ old('min_minutes', $item->min_minutes ?? 5) }}" required>
                                <span class="input-group-text">នាទី</span>
                            </div>
                            @error('min_minutes')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold" for="max_minutes">ដល់នាទីទី (Max Minutes)</label>
                            <div class="input-group">
                                <input type="number" min="0" max="1440" class="form-control @error('max_minutes') is-invalid @enderror"
                                       id="max_minutes" name="max_minutes" value="{{ old('max_minutes', $item->max_minutes) }}"
                                       placeholder="ទុកទទេ = គ្មានដែនកំណត់">
                                <span class="input-group-text">នាទី</span>
                            </div>
                            <div class="form-text">ទុកទទេ ប្រសិនបើចង់បាន "ចាប់ពី X នាទីឡើងទៅ"។</div>
                            @error('max_minutes')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold" for="delay_value">លោតក្រោយស្កែន (Delay After Scan)</label>
                            <div class="input-group">
                                <input type="number" min="0" max="3600" class="form-control @error('delay_value') is-invalid @enderror"
                                       id="delay_value" name="delay_value" value="{{ $defaultDelayValue }}" required>
                                <select class="form-select" name="delay_unit" style="max-width:110px">
                                    <option value="seconds" @selected($defaultDelayUnit === 'seconds')>វិនាទី (s)</option>
                                    <option value="minutes" @selected($defaultDelayUnit === 'minutes')>នាទី (m)</option>
                                </select>
                            </div>
                            <div class="form-text">0 = បង្ហាញភ្លាមក្រោយស្កែន, ឬដាក់រង់ចាំប៉ុន្មានវិនាទី/នាទី។</div>
                            @error('delay_value')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="apv-presets">
                        <span class="small text-muted align-self-center me-1">គំរូរហ័ស៖</span>
                        <button type="button" class="btn btn-xs btn-outline-secondary" data-preset-min="1" data-preset-max="10">1–10 នាទី</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary" data-preset-min="11" data-preset-max="30">11–30 នាទី</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary" data-preset-min="31" data-preset-max="">31+ នាទីឡើងទៅ</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary" data-preset-min="0" data-preset-max="">គ្រប់នាទី (0+)</button>
                    </div>
                    </div>
                </div>

                {{-- 2. Video Content (Upload OR URL) --}}
                <div class="apv-panel">
                    <h5 class="apv-panel-title">២. ខ្លឹមសារ &amp; ប្រភពវីដេអូ (Upload File ឬ ដាក់ Link URL)</h5>

                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="title">ចំណងជើង Popup <span class="text-danger">*</span></label>
                        <input type="text" class="form-control @error('title') is-invalid @enderror" id="title" name="title"
                               maxlength="180" required value="{{ old('title', $item->title) }}"
                               placeholder="ឧ. អបអរសាទរដែលមកទាន់ពេល! / សូមប្រយ័ត្នតាមផ្លូវ...">
                        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="message">សារខ្លីក្រោមវីដេអូ (Optional Message)</label>
                        <textarea class="form-control @error('message') is-invalid @enderror" id="message" name="message" rows="2"
                                  maxlength="2000" placeholder="សារលើកទឹកចិត្ត ឬរំលឹកបន្ថែម...">{{ old('message', $item->message) }}</textarea>
                        @error('message')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold" for="media_type">ប្រភេទវីដេអូ <span class="text-danger">*</span></label>
                            <select class="form-select @error('media_type') is-invalid @enderror" id="media_type" name="media_type">
                                <option value="video" @selected($selectedMediaType === 'video')>វីដេអូ MP4 (Upload ឬ URL)</option>
                                <option value="youtube" @selected($selectedMediaType === 'youtube')>YouTube Video / Shorts URL</option>
                                <option value="facebook" @selected($selectedMediaType === 'facebook')>Facebook Video / Reel URL</option>
                            </select>
                            @error('media_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-8">
                            <label class="form-label fw-semibold" for="media_url">Video URL (HTTPS Link)</label>
                            <input type="text" class="form-control @error('media_url') is-invalid @enderror" id="media_url" name="media_url"
                                   value="{{ old('media_url', $resolvedMediaUrl ?? $item->media_url) }}"
                                   placeholder="https://example.com/video.mp4 ឬ YouTube/Facebook URL">
                            @error('media_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="mt-3" id="upload-file-section">
                        <label class="form-label fw-semibold" for="media">ឬ Upload ឯកសារវីដេអូផ្ទាល់ចូល Server (MP4, MOV, WebM)</label>
                        <input type="file" class="form-control @error('media') is-invalid @enderror" id="media" name="media"
                               accept="video/mp4,video/quicktime,video/webm">
                        <div class="form-text">ប្រសិនបើ Upload ឯកសារថ្មី ប្រព័ន្ធនឹងប្រើឯកសារនោះជំនួស URL ខាងលើដោយស្វ័យប្រវត្តិ (ណែនាំវីដេអូខ្លី ៥–១៥ វិនាទី ទំហំតូចដើម្បី Cache លឿនលើទូរស័ព្ទ)។</div>
                        @error('media')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    @if($resolvedMediaUrl && $selectedMediaType === 'video')
                        <div class="mt-3 p-2 bg-light rounded border">
                            <div class="small fw-semibold mb-1">វីដេអូបច្ចុប្បន្ន (Preview):</div>
                            <video src="{{ $resolvedMediaUrl }}" controls style="max-height:220px;max-width:100%;border-radius:8px"></video>
                        </div>
                    @endif
                </div>
            </div>

            <div class="col-lg-4">
                {{-- 3. Display & Behavior --}}
                <div class="apv-panel">
                    <h5 class="apv-panel-title">៣. ការគ្រប់គ្រងការបង្ហាញ (Display Settings)</h5>

                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="display_frequency">ភាពញឹកញាប់នៃការលោត</label>
                        <select class="form-select" id="display_frequency" name="display_frequency">
                            @foreach($frequencies as $key => $label)
                                <option value="{{ $key }}" @selected(old('display_frequency', $item->display_frequency ?? 'always') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="skip_after_seconds">ប៊ូតុងបិទ (Skip Delay)</label>
                            <div class="input-group input-group-sm">
                                <input type="number" min="0" max="120" class="form-control" id="skip_after_seconds"
                                       name="skip_after_seconds" value="{{ old('skip_after_seconds', $item->skip_after_seconds ?? 0) }}">
                                <span class="input-group-text">s</span>
                            </div>
                            <div class="form-text">0 = បិទបានភ្លាមៗ</div>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="priority">អាទិភាព (Priority)</label>
                            <input type="number" min="-1000" max="1000" class="form-control form-control-sm" id="priority"
                                   name="priority" value="{{ old('priority', $item->priority ?? 0) }}">
                            <div class="form-text">លេខធំជាងត្រូវបានរើសមុន</div>
                        </div>
                    </div>

                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" id="auto_close" name="auto_close" value="1"
                               @checked(old('auto_close', $item->auto_close ?? true))>
                        <label class="form-check-label" for="auto_close">បិទ Popup ស្វ័យប្រវត្តិពេលវីដេអូចប់</label>
                    </div>

                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1"
                               @checked(old('is_active', $item->is_active ?? true))>
                        <label class="form-check-label fw-bold text-success" for="is_active">បើកដំណើរការ Rule នេះ (Active)</label>
                    </div>

                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold" for="starts_at">ចាប់ផ្ដើមពីថ្ងៃ (Optional)</label>
                            <input type="datetime-local" class="form-control form-control-sm" id="starts_at" name="starts_at"
                                   value="{{ old('starts_at', $item->starts_at?->format('Y-m-d\TH:i')) }}">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold" for="ends_at">ដល់ថ្ងៃ (Optional)</label>
                            <input type="datetime-local" class="form-control form-control-sm" id="ends_at" name="ends_at"
                                   value="{{ old('ends_at', $item->ends_at?->format('Y-m-d\TH:i')) }}">
                        </div>
                    </div>
                </div>

                {{-- 4. Audience Targeting --}}
                <div class="apv-panel">
                    <h5 class="apv-panel-title">៤. គោលដៅបុគ្គលិក (ទុកទទេ = គ្រប់គ្នា)</h5>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold" for="branch_ids">សាខា (Branches)</label>
                        <select class="form-select form-select-sm" id="branch_ids" name="branch_ids[]" multiple size="4">
                            @foreach($branches as $b)
                                <option value="{{ $b->id }}" @selected(in_array((int)$b->id, $selectedBranches, true))>{{ $b->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold" for="department_ids">ផ្នែក (Departments)</label>
                        <select class="form-select form-select-sm" id="department_ids" name="department_ids[]" multiple size="4">
                            @foreach($departments as $d)
                                <option value="{{ $d->id }}" @selected(in_array((int)$d->id, $selectedDepartments, true))>{{ $d->dept_name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-0">
                        <label class="form-label small fw-semibold" for="role_ids">តួនាទី (Roles)</label>
                        <select class="form-select form-select-sm" id="role_ids" name="role_ids[]" multiple size="4">
                            @foreach($roles as $r)
                                <option value="{{ $r->id }}" @selected(in_array((int)$r->id, $selectedRoles, true))>{{ $r->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary btn-lg fw-semibold">
                        {{ $item->exists ? 'រក្សាទុកការកែប្រែ' : 'រក្សាទុក & បើកដំណើរការ' }}
                    </button>
                    <a href="{{ route('admin.attendance.popup-videos.index') }}" class="btn btn-light">បោះបង់</a>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
(() => {
    const minuteWrap = document.getElementById('minute-rules-wrap');
    const syncTriggerVisibility = () => {
        const checked = document.querySelector('.apv-trigger-card input[type="radio"]:checked');
        const isIssue = checked?.dataset.isIssue === '1';
        minuteWrap.classList.toggle('d-none', isIssue);
    };

    document.querySelectorAll('.apv-trigger-card input[type="radio"]').forEach(radio => {
        radio.addEventListener('change', () => {
            document.querySelectorAll('.apv-trigger-card').forEach(c => c.classList.remove('selected'));
            radio.closest('.apv-trigger-card')?.classList.add('selected');
            syncTriggerVisibility();
        });
    });
    syncTriggerVisibility();

    document.querySelectorAll('[data-preset-min]').forEach(btn => {
        btn.addEventListener('click', () => {
            document.getElementById('min_minutes').value = btn.dataset.presetMin;
            document.getElementById('max_minutes').value = btn.dataset.presetMax;
        });
    });

    const mediaType = document.getElementById('media_type');
    const uploadWrap = document.getElementById('upload-file-section');
    const syncUploadVisibility = () => {
        uploadWrap.classList.toggle('d-none', mediaType.value !== 'video');
    };
    mediaType.addEventListener('change', syncUploadVisibility);
    syncUploadVisibility();
})();
</script>
@endsection
