@php $complete = old('list_type', 'complete') === 'complete'; @endphp
<div class="row">
    <div class="col-md-7 mb-3">
        <label class="form-label" for="{{ $prefix }}ListType">{{ __('index.salary_increase_list_type') }}</label>
        <select class="form-select" id="{{ $prefix }}ListType" name="list_type" required>
            <option value="complete" @selected($complete)>{{ __('index.salary_increase_list_complete') }}</option>
            <option value="new" @selected(!$complete)>{{ __('index.salary_increase_list_new') }}</option>
        </select>
        <div class="form-text">{{ __('index.salary_increase_list_help') }}</div>
    </div>
    <div class="col-md-5 mb-3">
        <label class="form-label" for="{{ $prefix }}DefaultDate">{{ __('index.salary_increase_default_date') }}</label>
        <input class="form-control" id="{{ $prefix }}DefaultDate" type="date" name="default_date" max="{{ now()->toDateString() }}" value="{{ old('default_date') }}">
        <div class="form-text">{{ __('index.salary_increase_default_date_help') }}</div>
    </div>
</div>
