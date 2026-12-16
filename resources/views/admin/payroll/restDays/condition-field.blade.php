{{-- Expects $field, $value and $label from conditions.blade.php. --}}
<div class="col-md-4 col-xl-3 mb-3">
    <label class="form-label" for="rule-{{ $field['key'] }}">{{ $label($field['key']) }}</label>
    @if($field['type'] === 'select')
        <select class="form-select" id="rule-{{ $field['key'] }}" name="{{ $field['key'] }}">
            @foreach($field['options'] as $option => $text)
                <option value="{{ $option }}" @selected($value($field['key']) === $option)>{{ $text }}</option>
            @endforeach
        </select>
    @elseif($field['type'] === 'month')
        <input class="form-control" id="rule-{{ $field['key'] }}" type="month" name="{{ $field['key'] }}" value="{{ $value($field['key']) }}">
    @else
        <input class="form-control" id="rule-{{ $field['key'] }}" type="number" min="0" max="{{ $field['max'] }}" step="{{ $field['step'] }}" name="{{ $field['key'] }}" value="{{ $value($field['key']) }}" @required(empty($field['optional']))>
    @endif
    @isset($field['help'])
        <small class="text-muted">{{ __('rest_days.condition_help.'.$field['help']) }}</small>
    @endisset
</div>
