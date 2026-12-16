{{-- Expects $restDays (saved details) and $currency. --}}
{{ __('rest_days.allowed') }}: {{ $restDays['allowed'] }} · {{ __('rest_days.not_worked') }}: {{ $restDays['not_worked'] }}
@if($restDays['extra'] > 0)
    · {{ __('rest_days.extra') }}: {{ $restDays['extra'] }} × {{ $currency.number_format((float) $restDays['daily_rate'], 2) }}@if((float) $restDays['multiplier'] !== 1.0) × {{ (float) $restDays['multiplier'] }}@endif = {{ $currency.number_format((float) $restDays['extra_amount'], 2) }}
@elseif($restDays['excess'] > 0)
    · {{ __('rest_days.excess') }}: {{ $restDays['excess'] }}
@endif
@if($restDays['not_employed'] > 0) · {{ __('rest_days.not_employed') }}: {{ $restDays['not_employed'] }}@endif
@unless($restDays['month_finished']) · {{ __('rest_days.month_open') }}@endunless
