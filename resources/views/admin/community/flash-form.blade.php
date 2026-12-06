@extends('layouts.master')
@section('title', $item->exists ? 'Edit Flash View' : 'Create Flash View')
@section('nav-head', $item->exists ? 'Edit announcement' : 'Create announcement')
@section('action', 'Form')
@section('styles')
<link rel="stylesheet" href="{{ asset('assets/css/flash-form.css') }}">
@endsection

@section('main-content')
<div class="fv-form">
    @include('admin.section.flash_message')
    @php($arrayError = fn ($field) => $errors->first($field) ?: collect($errors->get($field.'.*'))->flatten()->first())
    @php($birthdayMode = old('birthday_mode', $item->is_birthday_template ? 'automatic' : ($item->birthday_company_id ? 'manual' : 'standard')))
    @php($mediaType = old('media_type', $item->media_type ?? 'text'))
    @php($enabled = (bool) old('is_active', $item->is_active))
    <form method="post" enctype="multipart/form-data"
          action="{{ $item->exists ? route('admin.community.flash-update', $item) : route('admin.community.flash-store') }}" id="flash-form">
        @csrf
        <div class="fv-editor">
            <div class="fv-editor-column">
                <section class="fv-panel" aria-labelledby="content-heading">
                    <h2 class="fv-panel-title" id="content-heading">Content</h2>
                    <div class="fv-fields">
                        <div>
                            <label class="form-label" for="title">Title <span class="text-danger">*</span></label>
                            <input class="form-control @error('title') is-invalid @enderror" id="title" name="title"
                                   maxlength="180" required value="{{ old('title', $item->title) }}"
                                   placeholder="e.g. Office closure this Friday" @error('title') aria-describedby="title-error" @enderror>
                            @error('title')<div id="title-error" class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div>
                            <label class="form-label" for="body">Message or caption</label>
                            <textarea class="form-control @error('body') is-invalid @enderror" id="body" name="body"
                                      rows="3" maxlength="10000" @error('body') aria-describedby="body-error" @enderror>{{ old('body', $item->body) }}</textarea>
                            @error('body')<div id="body-error" class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="fv-char-count"><span id="body-count">{{ mb_strlen(old('body', $item->body ?? '')) }}</span> / 10,000</div>
                        </div>
                        <div class="fv-field-grid">
                            <div>
                                <label class="form-label" for="birthday_mode">Announcement type</label>
                                <select class="form-select @error('birthday_mode') is-invalid @enderror" id="birthday_mode" name="birthday_mode">
                                    <option value="standard" @selected($birthdayMode === 'standard')>Standard</option>
                                    <option value="manual" @selected($birthdayMode === 'manual')>Birthday · Manual</option>
                                    <option value="automatic" @selected($birthdayMode === 'automatic')>Birthday · Automatic</option>
                                </select>
                                @error('birthday_mode')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div>
                                <label class="form-label" for="media_type">Popup format</label>
                                <select class="form-select @error('media_type') is-invalid @enderror" id="media_type" name="media_type"
                                        @error('media_type') aria-describedby="media-type-error" @enderror>
                                    @foreach($types as $type)
                                        <option value="{{ $type }}" @selected($mediaType === $type)>{{ [
                                            'text' => 'Text', 'document' => 'Document', 'video' => 'Video',
                                            'slideshow' => 'Slideshow', 'youtube' => 'YouTube video',
                                            'facebook' => 'Facebook video',
                                        ][$type] ?? ucfirst($type) }}</option>
                                    @endforeach
                                </select>
                                @error('media_type')<div id="media-type-error" class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <div id="birthday-company" @class(['d-none' => $birthdayMode === 'standard'])>
                            <label class="form-label" for="birthday_company_id">Company</label>
                            <select class="form-select @error('birthday_company_id') is-invalid @enderror" id="birthday_company_id" name="birthday_company_id">
                                <option value="">Select a company</option>
                                @foreach($companies ?? [] as $company)
                                    <option value="{{ $company->id }}" @selected((int) old('birthday_company_id', $item->birthday_company_id) === (int) $company->id)>{{ $company->name }}</option>
                                @endforeach
                            </select>
                            @error('birthday_company_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <p id="birthday-template-help" @class(['form-text', 'd-none' => $birthdayMode !== 'automatic'])>
                                Checks birthdays at 07:05 ({{ config('app.timezone') }}). Use <code>{name}</code> in the title or message. Audience filters apply to birthdays and recipients.
                            </p>
                        </div>
                        <div id="media-inputs" @class([
                            'fv-field-grid', 'd-none' => in_array($mediaType, ['text', 'slideshow'], true),
                            'fv-has-upload' => in_array($mediaType, ['image', 'video', 'document'], true),
                        ])>
                            <div id="media-url-wrap" @class(['d-none' => in_array($mediaType, ['text', 'slideshow'], true)])>
                                <label class="form-label" for="media_url">Media URL</label>
                                <textarea class="form-control @error('media_url') is-invalid @enderror" id="media_url" name="media_url"
                                          rows="1" aria-describedby="media-url-help @error('media_url') media-url-error @enderror">{{ old('media_url', $item->media_url) }}</textarea>
                                @error('media_url')<div id="media-url-error" class="invalid-feedback">{{ $message }}</div>@enderror
                                <div id="media-url-help" class="form-text">Use an HTTPS link.</div>
                            </div>
                            <div id="media-file-wrap" @class(['d-none' => !in_array($mediaType, ['image', 'video', 'document'], true)])>
                                <label class="form-label" for="media">Or upload a file</label>
                                <input class="form-control @error('media') is-invalid @enderror" type="file" name="media" id="media"
                                       aria-describedby="media-help @error('media') media-error @enderror">
                                @error('media')<div id="media-error" class="invalid-feedback">{{ $message }}</div>@enderror
                                <div id="media-help" class="form-text"></div>
                            </div>
                        </div>
                        <fieldset id="slides-wrap" @class(['d-none' => $mediaType !== 'slideshow']) @disabled($mediaType !== 'slideshow')>
                            <legend class="fv-label">Slideshow images</legend>
                            <p class="form-text mt-0">Add 2–10 images in order. Use HTTPS links or JPG, PNG, GIF, or WebP files up to 10 MB each.</p>
                            @error('slides')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div id="slide-rows" class="fv-fields">
                                @foreach(array_slice((array) old('slides', array_map(fn ($url) => ['url' => $url], $slideUrls ?? [])), 0, 10, true) ?: [[], []] as $index => $slide)
                                    @include('admin.community.flash-slide-row', ['index' => $index, 'slideUrl' => data_get($slide, 'url')])
                                @endforeach
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="add-slide">Add image</button>
                            <template id="slide-row-template">
                                @include('admin.community.flash-slide-row', ['index' => '__INDEX__', 'slideUrl' => ''])
                            </template>
                        </fieldset>
                        <details class="fv-optional" @if(old('link_url', $item->link_url) || old('link_label', $item->link_label) || $errors->hasAny(['link_url', 'link_label'])) open @endif>
                            <summary>Action button <span class="text-muted fw-normal">Optional</span></summary>
                            <div class="fv-field-grid mt-2">
                                <div>
                                    <label class="form-label" for="link_url">Button URL</label>
                                    <input class="form-control @error('link_url') is-invalid @enderror" id="link_url" type="url" name="link_url"
                                           value="{{ old('link_url', $item->link_url) }}" placeholder="https://hr.example.com/policy">
                                    @error('link_url')<div id="link-url-error" class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div>
                                    <label class="form-label" for="link_label">Button label</label>
                                    <input class="form-control @error('link_label') is-invalid @enderror" id="link_label" name="link_label"
                                           maxlength="80" value="{{ old('link_label', $item->link_label) }}" placeholder="Learn more">
                                    @error('link_label')<div id="link-label-error" class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                        </details>
                    </div>
                </section>
                <section class="fv-panel fv-audience-launcher" aria-labelledby="audience-heading">
                    <div>
                        <h2 class="fv-panel-title" id="audience-heading">Audience</h2>
                        <div id="audience-launcher-summary" class="fv-secondary">All eligible employees</div>
                    </div>
                    <button class="btn btn-outline-primary btn-sm" type="button" id="open-audience-dialog" aria-haspopup="dialog" aria-controls="audience-dialog">
                        Select audience
                    </button>
                </section>
                <dialog class="fv-audience-dialog" id="audience-dialog" aria-labelledby="audience-dialog-title"
                        data-employee-url="{{ route('admin.community.flash-employees') }}"
                        data-has-errors="{{ (bool) ($arrayError('role_ids') || $arrayError('branch_ids') || $arrayError('department_group_ids') || $arrayError('department_ids') || $arrayError('employee_ids')) }}">
                    <div class="fv-audience-dialog-head">
                        <div>
                            <h5 id="audience-dialog-title">Select announcement audience</h5>
                            <div class="small text-muted">Employees must match every filter you set. Leave a filter empty to include all options.</div>
                        </div>
                        <button class="btn btn-sm btn-light" type="button" data-close-audience aria-label="Close audience selector">&times;</button>
                    </div>
                    <div class="fv-audience-dialog-body">
                        <div class="fv-audience-modal-grid">
                            @include('admin.community.flash-audience-filter', [
                                'group' => 'Roles', 'name' => 'role_ids', 'options' => collect($roles)->pluck('name', 'id'),
                                'selectedIds' => array_map('intval', (array) old('role_ids', $item->role_ids ?? [])),
                            ])
                            @include('admin.community.flash-audience-filter', [
                                'group' => 'Branches', 'name' => 'branch_ids', 'options' => collect($branches ?? [])->pluck('name', 'id'),
                                'selectedIds' => array_map('intval', (array) old('branch_ids', $item->branch_ids ?? [])),
                            ])
                            @include('admin.community.flash-audience-filter', [
                                'group' => 'Departments', 'name' => 'department_group_ids', 'options' => $departmentOptions ?? [],
                                'selectedIds' => array_map('intval', (array) old('department_group_ids', $item->department_group_ids ?? [])),
                                'legacyOptions' => $legacyDepartmentOptions ?? [],
                                'legacyError' => $arrayError('department_ids'),
                            ])
                        </div>
                        <div class="mt-2" data-audience-picker data-group="Employees" data-field="employee_ids">
                            <details class="fv-audience-picker {{ $arrayError('employee_ids') ? 'border-danger' : '' }}" id="employee-dropdown">
                                <summary>Employees <span data-audience-count>All matching</span></summary>
                                <label class="form-label mt-2" for="employee-search">Search by name or employee code</label>
                                <input class="form-control" id="employee-search" data-audience-search type="search" maxlength="100" autocomplete="off">
                                <div class="fv-audience-options" id="employee-options"></div>
                                <p class="small text-muted mb-0 mt-2" id="employee-search-status" role="status"></p>
                                <div class="d-flex flex-wrap gap-2 mt-2">
                                    <button class="btn btn-sm btn-outline-secondary" type="button" id="employee-more" hidden>Show more</button>
                                    <button class="btn btn-sm btn-link" type="button" data-clear-audience>Clear</button>
                                </div>
                            </details>
                            <div id="selected-employees">
                                @foreach($selectedEmployeeIds ?? [] as $employeeId)
                                    <input type="hidden" name="employee_ids[]" value="{{ $employeeId }}" data-audience-value
                                           data-label="{{ $employeeNames[$employeeId] ?? 'Employee #'.$employeeId }}">
                                @endforeach
                            </div>
                            <div class="fv-audience-chips" data-audience-chips></div>
                            @if($arrayError('employee_ids'))<div class="fv-audience-error">{{ $arrayError('employee_ids') }}</div>@endif
                        </div>
                        <div class="fv-audience-target mt-2" id="audience-preview" aria-live="polite">All eligible employees</div>
                        <p class="small text-muted mt-2 mb-0">Employees also need Flash View access in the app.</p>
                    </div>
                    <div class="fv-audience-dialog-foot">
                        <button class="btn btn-primary ms-auto" type="button" data-close-audience>Done</button>
                    </div>
                </dialog>
            </div>
            <div class="fv-editor-column">
                <section class="fv-panel" aria-labelledby="delivery-heading">
                    <div class="fv-panel-heading">
                        <h2 class="fv-panel-title" id="delivery-heading">Delivery</h2>
                        <span class="fv-secondary">{{ config('app.timezone') }}</span>
                    </div>
                    <div class="fv-fields">
                        <div class="fv-field-grid">
                            <div>
                                <label class="form-label" for="starts_at">Starts</label>
                                <input class="form-control @error('starts_at') is-invalid @enderror" type="datetime-local" id="starts_at" name="starts_at"
                                       value="{{ old('starts_at', $item->starts_at?->format('Y-m-d\TH:i')) }}" aria-describedby="starts-help @error('starts_at') starts-error @enderror">
                                @error('starts_at')<div id="starts-error" class="invalid-feedback">{{ $message }}</div>@enderror
                                <div class="form-text" id="starts-help">Blank starts immediately.</div>
                            </div>
                            <div>
                                <label class="form-label" for="ends_at">Ends</label>
                                <input class="form-control @error('ends_at') is-invalid @enderror" type="datetime-local" id="ends_at" name="ends_at"
                                       value="{{ old('ends_at', $item->ends_at?->format('Y-m-d\TH:i')) }}" aria-describedby="ends-help @error('ends_at') ends-error @enderror">
                                @error('ends_at')<div id="ends-error" class="invalid-feedback">{{ $message }}</div>@enderror
                                <div class="form-text" id="ends-help">Blank keeps it active.</div>
                            </div>
                        </div>
                        <div class="fv-field-grid">
                            <div>
                                <label class="form-label" for="display_policy">Frequency</label>
                                <select class="form-select @error('display_policy') is-invalid @enderror" id="display_policy" name="display_policy">
                                    <option value="once" @selected(old('display_policy', $item->display_policy) !== 'session')>Once per employee</option>
                                    <option value="session" @selected(old('display_policy', $item->display_policy) === 'session')>Every app session</option>
                                </select>
                                @error('display_policy')<div id="display-policy-error" class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div>
                                <label class="form-label" for="priority">Priority</label>
                                <input class="form-control @error('priority') is-invalid @enderror" id="priority" type="number" name="priority" min="-1000" max="1000"
                                       value="{{ old('priority', $item->priority ?? 0) }}" required aria-describedby="priority-help @error('priority') priority-error @enderror">
                                @error('priority')<div id="priority-error" class="invalid-feedback">{{ $message }}</div>@enderror
                                <div class="form-text" id="priority-help">Higher appears first.</div>
                            </div>
                        </div>
                        <div class="fv-delivery-options">
                            <input type="hidden" name="is_active" value="0">
                            <label class="fv-check">
                                <input class="form-check-input" id="is_active" type="checkbox" name="is_active" value="1" @checked($enabled)>
                                <span><strong>Enable announcement</strong><small>Leave off to save a draft.</small></span>
                            </label>
                            <label @class(['fv-check', 'd-none' => $birthdayMode === 'automatic']) id="flash-alert-now">
                                <input class="form-check-input" type="checkbox" name="alert_now" value="1" @checked(old('alert_now')) @disabled($birthdayMode === 'automatic')>
                                <span><strong>Send push alert on save</strong><small>Requires an enabled announcement that is live.</small></span>
                            </label>
                            @if($item->exists)
                                <label class="fv-check">
                                    <input class="form-check-input" type="checkbox" name="show_again" value="1" @checked(old('show_again'))>
                                    <span><strong>Show again after dismissal</strong><small>Saving creates a new revision.</small></span>
                                </label>
                            @endif
                        </div>
                    </div>
                </section>
                <section class="fv-panel" aria-labelledby="preview-heading">
                    <div class="fv-panel-heading">
                        <h2 class="fv-panel-title" id="preview-heading">Employee preview</h2>
                        <span class="fv-secondary" id="preview-format"></span>
                    </div>
                    <div class="fv-preview-stage">
                        <div class="fv-phone" aria-label="Mobile app announcement preview">
                            <div class="fv-phone-screen">
                                <div class="fv-phone-status" aria-hidden="true"><span>9:41</span><span>● ● ●　▰</span></div>
                                <div class="fv-phone-appbar"><span class="fv-phone-brand">KY</span><span>Employee App</span><span class="fv-phone-avatar" aria-hidden="true"></span></div>
                                <div class="fv-phone-home" aria-hidden="true"><span class="fv-home-title"></span><span class="fv-home-card"></span><span class="fv-home-card"></span></div>
                                <div class="fv-phone-dimmer" aria-hidden="true"></div>
                                <div class="fv-phone-popup-layer">
                                    <div class="fv-phone-popup">
                                        <div class="fv-popup-heading">
                                            <span class="fv-popup-icon" id="preview-icon" aria-hidden="true">⚡</span>
                                            <h3 id="preview-title">{{ old('title', $item->title) ?: 'Announcement title' }}</h3>
                                        </div>
                                        <p id="preview-body">{{ old('body', $item->body) }}</p>
                                        <div id="preview-media" class="fv-preview-media"></div>
                                        <a id="preview-link" class="fv-popup-link d-none" target="_blank" rel="noopener">Open link</a>
                                        <div class="fv-popup-actions"><span>Close</span></div>
                                    </div>
                                </div>
                                <div class="fv-phone-nav" aria-hidden="true"><span></span><span></span><span></span></div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
        <div class="fv-actions-bar">
            <span class="fv-draft-state" id="editor-status" aria-live="polite">{{ $enabled ? 'Enabled' : 'Draft' }}</span>
            <div class="fv-actions">
                <a href="{{ route('admin.community.flashes') }}" class="btn btn-light">Cancel</a>
                <button class="btn btn-primary" type="submit">{{ $item->exists ? 'Save changes' : 'Save announcement' }}</button>
            </div>
        </div>
    </form>
</div>
<script>
(() => {
  let objectUrl;
  let previewIndex = 0;
  const field = id => document.getElementById(id);
  const syncPreviewIcon = () => {
    const mode = field('birthday_mode').value;
    const type = field('media_type').value;
    const icons = {text: '⚡', image: '▧', document: '▤', video: '▶', youtube: '▶', facebook: '▶', slideshow: '▧', link: '↗'};
    field('preview-icon').textContent = mode === 'standard' ? (icons[type] || icons.text) : '🎂';
  };
  const syncBirthdayMode = () => {
    const mode = field('birthday_mode').value;
    const automatic = mode === 'automatic';
    field('birthday-company').classList.toggle('d-none', mode === 'standard');
    field('birthday_company_id').required = mode !== 'standard';
    field('birthday-template-help').classList.toggle('d-none', !automatic);
    field('flash-alert-now').classList.toggle('d-none', automatic);
    field('flash-alert-now').querySelector('input').disabled = automatic;
    syncPreviewIcon();
  };
  field('birthday_mode').addEventListener('change', syncBirthdayMode);
  syncBirthdayMode();
  const previewCopy = () => {
    field('preview-title').textContent = field('title').value || 'Announcement title';
    field('preview-body').textContent = field('body').value;
    const actionUrl = mediaPreviewUrl(field('link_url').value.trim(), false);
    field('preview-link').classList.toggle('d-none', !actionUrl);
    if (actionUrl) {
      field('preview-link').href = actionUrl;
      field('preview-link').textContent = field('link_label').value || 'Open link';
    } else {
      field('preview-link').removeAttribute('href');
    }
  };
  const preview = () => {
    const holder = field('preview-media'); holder.replaceChildren();
    if (objectUrl) URL.revokeObjectURL(objectUrl);
    objectUrl = undefined;
    const type = field('media_type').value;
    const file = field('media').disabled ? undefined : field('media').files[0];
    let value = field('media_url').disabled ? '' : field('media_url').value.trim();
    const iframe = value.match(/<iframe\b[^>]*\bsrc=["']([^"']+)["']/i);
    if (iframe) value = iframe[1].replaceAll('&amp;', '&');
    if (file && ['image', 'video'].includes(type)) value = objectUrl = URL.createObjectURL(file);
    if (type === 'slideshow') {
      const images = slideRows().map(row => ({
        file: row.querySelector('[data-slide-file]').files[0],
        url: mediaPreviewUrl(row.querySelector('[data-slide-url]').value.trim())
      })).filter(image => image.file || image.url);
      if (!images.length) return;
      previewIndex = Math.min(previewIndex, images.length - 1);
      const slide = images[previewIndex];
      const image = document.createElement('img');
      image.src = slide.file ? (objectUrl = URL.createObjectURL(slide.file)) : slide.url;
      image.alt = 'Slide ' + (previewIndex + 1);
      holder.append(image);
      const controls = document.createElement('div');
      controls.className = 'd-flex align-items-center justify-content-between mt-2';
      const counter = document.createElement('span');
      counter.textContent = (previewIndex + 1) + ' / ' + images.length;
      counter.setAttribute('aria-live', 'polite');
      const buttons = ['Previous', 'Next'].map((label, index) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-sm btn-outline-secondary';
        button.textContent = label;
        button.disabled = images.length < 2;
        button.onclick = () => {
          previewIndex = (previewIndex + (index === 0 ? -1 : 1) + images.length) % images.length;
          preview();
          field('preview-media').querySelectorAll('button')[index]?.focus();
        };
        return button;
      });
      controls.append(buttons[0], counter, buttons[1]);
      holder.append(controls);
      return;
    }
    if (type === 'text' || (!value && !file)) return;
    if (file && type === 'document') {
      const documentLink = document.createElement('span');
      documentLink.className = 'btn btn-sm btn-outline-secondary';
      documentLink.textContent = 'Selected file: ' + file.name;
      holder.append(documentLink);
      return;
    }
    try {
      const url = new URL(value);
      if (!file && !mediaPreviewUrl(value)) throw Error();
      let element;
      if (type === 'image') { element = document.createElement('img'); element.src = value; element.alt = 'Announcement image'; }
      else if (type === 'video') { element = document.createElement('video'); element.src = value; element.controls = true; element.preload = 'metadata'; }
      else if (type === 'youtube') {
        let id;
        if (url.hostname === 'youtu.be') id = url.pathname.slice(1);
        else if (['youtube.com','www.youtube.com','m.youtube.com','www.youtube-nocookie.com'].includes(url.hostname)) id = url.searchParams.get('v') || url.pathname.match(/^\/(?:embed|shorts|live)\/([\w-]+)/)?.[1];
        if (!/^[\w-]{11}$/.test(id || '')) throw Error();
        element = document.createElement('iframe'); element.src = 'https://www.youtube.com/embed/' + id;
      } else if (type === 'facebook') {
        if (!['facebook.com','www.facebook.com','m.facebook.com','web.facebook.com'].includes(url.hostname)) throw Error();
        element = document.createElement('iframe'); element.src = url.pathname === '/plugins/video.php' ? url.href : 'https://www.facebook.com/plugins/video.php?href=' + encodeURIComponent(url.href);
      } else { element = document.createElement('a'); element.href = url.href; element.textContent = type === 'document' ? 'Open document' : 'Open link'; element.target = '_blank'; element.rel = 'noopener'; element.className = 'btn btn-sm btn-outline-secondary'; }
      element.style.maxWidth = '100%';
      if (element.tagName === 'IFRAME') { element.title = 'Video preview'; element.allowFullscreen = true; }
      holder.append(element);
    } catch (_) { holder.textContent = 'Enter a supported HTTPS media URL to preview.'; }
  };
  ['title', 'body', 'link_url', 'link_label'].forEach(id => field(id).addEventListener('input', previewCopy));
  field('media_url').addEventListener('input', preview);
  field('media').addEventListener('change', preview);
  field('body').addEventListener('input', () => field('body-count').textContent = field('body').value.length);
  const slideList = field('slide-rows');
  const slideRows = () => Array.from(slideList.children);
  const mediaPreviewUrl = (value, allowUpload = true) => {
    try {
      const url = new URL(value);
      if (!url.username && !url.password && (url.protocol === 'https:' ||
          (allowUpload && url.origin === location.origin && url.pathname.startsWith('/storage/community/')))) return url.href;
    } catch (_) {}
    return null;
  };
  const syncSlideRows = () => {
    const rows = slideRows();
    rows.forEach((row, index) => {
      row.querySelector('[data-slide-title]').textContent = 'Slide ' + (index + 1);
      row.querySelectorAll('input').forEach(input => {
        const fieldName = input.type === 'file' ? 'file' : 'url';
        const id = 'slide-' + index + '-' + fieldName;
        input.previousElementSibling.htmlFor = id;
        input.id = id;
        input.name = 'slides[' + index + '][' + fieldName + ']';
      });
      row.querySelector('[data-slide-action="up"]').disabled = index === 0;
      row.querySelector('[data-slide-action="down"]').disabled = index === rows.length - 1;
    });
    field('add-slide').disabled = rows.length >= 10;
  };
  slideList.addEventListener('input', preview);
  slideList.addEventListener('click', event => {
    const button = event.target.closest('[data-slide-action]');
    if (!button) return;
    const row = button.closest('[data-flash-slide]');
    switch (button.dataset.slideAction) {
      case 'up': slideList.insertBefore(row, row.previousElementSibling); break;
      case 'down': slideList.insertBefore(row.nextElementSibling, row); break;
      case 'remove': row.remove(); break;
    }
    syncSlideRows();
    if (button.isConnected && !button.disabled) button.focus();
    else if (row.isConnected) row.querySelector('[data-slide-url]').focus();
    else field('add-slide').focus();
    preview();
  });
  field('add-slide').addEventListener('click', () => {
    slideList.append(field('slide-row-template').content.cloneNode(true));
    syncSlideRows();
    slideList.lastElementChild.querySelector('[data-slide-url]').focus();
  });
  syncSlideRows();
  const syncMediaFields = () => {
    const type = field('media_type').value;
    syncPreviewIcon();
    const slideshow = type === 'slideshow';
    field('slides-wrap').classList.toggle('d-none', !slideshow);
    field('slides-wrap').disabled = !slideshow;
    field('media-url-wrap').classList.toggle('d-none', type === 'text' || slideshow);
    field('media_url').disabled = type === 'text' || slideshow;
    const fileTypes = {
      image: 'image/jpeg,image/png,image/gif,image/webp',
      video: 'video/mp4,video/quicktime,video/webm',
      document: '.pdf,.doc,.docx,.xls,.xlsx'
    };
    field('media-file-wrap').classList.toggle('d-none', !fileTypes[type]);
    field('media-inputs').classList.toggle('d-none', type === 'text' || slideshow);
    field('media-inputs').classList.toggle('fv-has-upload', Boolean(fileTypes[type]));
    field('media').disabled = !fileTypes[type];
    field('media').accept = fileTypes[type] || '';
    field('media-help').textContent = {
      image: 'JPG, PNG, GIF, or WebP · up to 100 MB',
      video: 'MP4, MOV, or WebM · up to 2 GB',
      document: 'PDF, Word, or Excel · up to 25 MB'
    }[type] || '';
    field('media-url-help').textContent = {
      youtube: 'Paste a public YouTube video link or embed code.',
      facebook: 'Paste the full public Facebook video link or embed code.'
    }[type] || 'Use a direct HTTPS link.';
    const placeholders = {
      image: 'https://example.com/banner.jpg',
      video: 'https://example.com/training.mp4',
      document: 'https://example.com/policy.pdf',
      youtube: 'https://www.youtube.com/watch?v=ScMzIvxBSi4',
      facebook: 'https://www.facebook.com/watch/?v=123456789',
      link: 'https://example.com'
    };
    field('media_url').placeholder = placeholders[type] || '';
    field('preview-format').textContent = field('media_type').selectedOptions[0]?.textContent || '';
    preview();
  };
  field('media_type').addEventListener('change', syncMediaFields);
  const end = field('ends_at'), start = field('starts_at');
  start.addEventListener('change', () => { end.min = start.value; });
  if (start.value) end.min = start.value;

  const updateStatus = () => {
    const enabled = field('is_active').checked;
    const status = field('editor-status');
    status.textContent = enabled ? 'Enabled' : 'Draft';
    status.dataset.enabled = String(enabled);
  };
  field('is_active').addEventListener('change', updateStatus);
  updateStatus();
  previewCopy();
  syncMediaFields();
})();
</script>
<script src="{{ asset('assets/js/flash-audience.js') }}" defer></script>
@endsection
