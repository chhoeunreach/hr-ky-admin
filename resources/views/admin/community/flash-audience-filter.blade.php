<div data-audience-picker data-group="{{ $group }}" data-field="{{ $name }}">
    <details class="fv-audience-picker {{ $arrayError($name) ? 'border-danger' : '' }}">
        <summary>{{ $group }} <span data-audience-count>All</span></summary>
        <input class="form-control mt-2" data-audience-search type="search" placeholder="Search {{ strtolower($group) }}"
               aria-label="Search {{ strtolower($group) }}" autocomplete="off">
        <div class="fv-audience-options">
            @foreach($options as $id => $label)
                <label class="fv-audience-option" data-audience-option data-label="{{ $label }}">
                    <input type="checkbox" name="{{ $name }}[]" value="{{ $id }}" data-audience-value
                           @checked(in_array((int) $id, $selectedIds, true))>
                    <span>{{ $label }}</span>
                </label>
            @endforeach
            <div class="small text-muted p-2" data-no-options hidden>No matches</div>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-2">
            <button class="btn btn-sm btn-outline-secondary" type="button" data-select-visible>Select visible</button>
            <button class="btn btn-sm btn-link" type="button" data-clear-audience>Clear</button>
        </div>
    </details>
    <div class="fv-audience-chips" data-audience-chips></div>
    @if($arrayError($name))<div class="fv-audience-error">{{ $arrayError($name) }}</div>@endif
</div>
