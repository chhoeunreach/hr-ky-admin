@php
    $missingEmployees = $missingEmployees ?? [];
    $alertGroups = array_filter(['negative' => $alerts['negative'] ?? [], 'zero' => $alerts['zero'] ?? [], 'missing' => $missingEmployees]);
@endphp
@if(!empty($changedSalaries) && empty($isPreview))
    <div class="alert alert-danger small" data-payroll-changed>
        <strong>{{ __('index.monthly_payroll_changed', ['count' => count($changedSalaries)]) }}</strong>
        <p class="mb-1">{{ __('index.monthly_payroll_changed_help') }}</p>
        <details>
            <summary>{{ __('index.monthly_payroll_changed_names') }}</summary>
            <ul class="mb-1">
                @foreach($changedSalaries as $person)
                    <li>{{ $person['username'] }} {{ $person['name'] }} · {{ $currency.number_format($person['old'], 2) }} → <strong>{{ $currency.number_format($person['new'], 2) }}</strong></li>
                @endforeach
            </ul>
        </details>
    </div>
@endif
@if($alertGroups)
    <div class="alert alert-warning small" data-payroll-alerts>
        <strong>{{ __('index.monthly_payroll_alerts') }}</strong>
        @foreach($alertGroups as $group => $people)
            <details class="mt-1">
                <summary>{{ __('index.monthly_payroll_alert_'.$group, ['count' => count($people)]) }}</summary>
                <ul class="mb-1">
                    @foreach($people as $person)
                        @php
                            $name = trim(($person['username'] ?? $person['employee']['username'] ?? '').' '.($person['name'] ?? $person['employee']['name'] ?? ''));
                        @endphp
                        <li>{{ $name }}
                            @if($group === 'negative')
                                · -{{ $currency.number_format(abs($person['net']), 2) }}
                            @elseif($group === 'missing')
                                · {{ __('index.monthly_payroll_missing_'.$person['reason']) }}
                            @endif
                        </li>
                    @endforeach
                </ul>
            </details>
        @endforeach
    </div>
@endif
