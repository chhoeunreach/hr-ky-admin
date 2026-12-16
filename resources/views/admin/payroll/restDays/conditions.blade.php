{{-- Expects $conditions, $conditionsReady, $canEditGeneral, $positions and $departments. --}}
@php
    $value = fn (string $key) => old($key, $conditions[$key]);
    $rates = array_values((array) old('bonus_rates', $conditions['bonus_rates']));
    $label = fn (string $key) => trans('rest_days.conditions')[$key];
    $number = fn (string $key, $max, $step = 1) => ['key' => $key, 'type' => 'number', 'max' => $max, 'step' => $step];
    $select = fn (string $key, string $options) => ['key' => $key, 'type' => 'select', 'options' => trans('rest_days.options.'.$options)];
    $groups = [
        'days' => [
            $number('divisor', 31) + ['help' => 'divisor'],
            $number('cut_unpaid_leave', 5, 0.01) + ['help' => 'cut'], $number('cut_absence', 5, 0.01) + ['help' => 'cut'], $number('cut_day_off', 5, 0.01) + ['help' => 'cut'],
            $select('round_deduction', 'round'), $select('round_extra', 'round'),
        ],
        'other' => [
            $select('loan', 'loan'), ['key' => 'loan_from', 'type' => 'month', 'help' => 'loan_from'],
            $select('increase_start', 'increase_start'), $number('late_minutes', 600),
        ],
    ];
    $bonusFields = [
        $number('bonus_default', 100000, 0.01),
        $number('bonus_missed_days', 31) + ['help' => 'bonus_missed_days'], $number('bonus_max_day_off', 31) + ['help' => 'bonus_max_day_off', 'optional' => true],
    ];
@endphp
<div class="card mb-3" id="payrollConditions"><div class="card-body">
    <h5>{{ __('rest_days.conditions_title') }}</h5>
    <p class="text-muted small">{{ __('rest_days.conditions_help') }}</p>
    @unless($conditionsReady)<div class="alert alert-warning">{{ __('rest_days.conditions_not_ready') }}</div>@endunless
    <form method="post" action="{{ route('admin.monthly-rest-days.conditions') }}">
        @csrf @method('PUT')
        <fieldset @disabled(!$canEditGeneral || !$conditionsReady)>
            <h6 class="border-bottom pb-2">{{ __('rest_days.groups.bonus') }}</h6>
            <p class="mb-2">{{ __('rest_days.reward_help') }}</p>
            @foreach(trans('rest_days.options.reward') as $option => $text)
                <div class="form-check mb-2">
                    <input class="form-check-input" type="radio" name="reward" id="reward-{{ $option }}" value="{{ $option }}" @checked($value('reward') === $option)>
                    <label class="form-check-label" for="reward-{{ $option }}"><strong>{{ $text }}</strong>
                        <small class="text-muted d-block">{{ __('rest_days.condition_help.reward_'.$option) }}</small></label>
                </div>
            @endforeach
            <div class="border rounded p-3 my-3" data-reward-section="extra">
                <label for="restMultiplier" class="form-label">{{ __('rest_days.multiplier') }}</label>
                <input id="restMultiplier" class="form-control" style="max-width: 160px" type="number" min="0" max="5" step="0.01" name="multiplier" value="{{ old('multiplier', empty($settings->rules) ? 2 : (float) $settings->multiplier) }}" required>
                <small class="text-muted">{{ __('rest_days.multiplier_help') }}</small>
                <div class="small mt-2" data-reward-example></div>
            </div>
            <div class="border rounded p-3 my-3" data-reward-section="bonus">
            <div class="row">
                @foreach($bonusFields as $field)
                    @include('admin.payroll.restDays.condition-field')
                @endforeach
            </div>
            @foreach(['bonus_require_checkout', 'bonus_allow_time_leave'] as $switch)
            <div class="form-check form-switch mb-3">
                <input type="hidden" name="{{ $switch }}" value="0">
                <input class="form-check-input" type="checkbox" role="switch" id="rule-{{ $switch }}" name="{{ $switch }}" value="1" @checked($value($switch))>
                <label class="form-check-label" for="rule-{{ $switch }}">{{ $label($switch) }}</label>
            </div>
            @endforeach
            <div class="fw-bold">{{ $label('bonus_rates') }}</div>
            <p class="text-muted small mb-2">{{ __('rest_days.condition_help.bonus_rates') }}</p>
            <div id="bonusRates">
                {{-- The last row is empty, so a rate can be added. --}}
                @foreach(array_merge($rates, [['match' => 'position', 'text' => '', 'amount' => '']]) as $index => $rate)
                <div class="row g-2 mb-2" data-bonus-rate>
                    <div class="col-4"><select class="form-select" name="bonus_rates[{{ $index }}][match]" aria-label="{{ $label('bonus_rates.*.match') }}">
                        @foreach(trans('rest_days.options.match') as $option => $text)
                            <option value="{{ $option }}" @selected(($rate['match'] ?? '') === $option)>{{ $text }}</option>
                        @endforeach
                    </select></div>
                    <div class="col-5"><input class="form-control" name="bonus_rates[{{ $index }}][text]" value="{{ $rate['text'] ?? '' }}" maxlength="191" list="bonusRateNames" aria-label="{{ $label('bonus_rates.*.text') }}"></div>
                    <div class="col-3"><input class="form-control" type="number" min="0" max="100000" step="0.01" name="bonus_rates[{{ $index }}][amount]" value="{{ $rate['amount'] ?? '' }}" aria-label="{{ $label('bonus_rates.*.amount') }}"></div>
                </div>
                @endforeach
            </div>
            <datalist id="bonusRateNames">
                @foreach($positions->concat($departments)->filter()->unique() as $name)
                    <option value="{{ $name }}"></option>
                @endforeach
            </datalist>
            <button class="btn btn-outline-primary btn-sm" type="button" id="addBonusRate">+ {{ __('rest_days.add_row') }}</button>
            </div>

            @foreach($groups as $group => $fields)
            <h6 class="border-bottom pb-2">{{ __('rest_days.groups.'.$group) }}</h6>
            @if($group === 'days')
                <p class="text-muted small">{{ __('rest_days.condition_help.days') }}</p>
            @endif
            <div class="row">
                @foreach($fields as $field)
                    @include('admin.payroll.restDays.condition-field')
                @endforeach
            </div>
            @endforeach
            <div class="form-check form-switch mb-3">
                <input type="hidden" name="include_without_joining_date" value="0">
                <input class="form-check-input" type="checkbox" role="switch" id="ruleJoining" name="include_without_joining_date" value="1" @checked($value('include_without_joining_date'))>
                <label class="form-check-label" for="ruleJoining">{{ $label('include_without_joining_date') }}</label>
            </div>
            <button class="btn btn-primary" type="submit">{{ __('rest_days.save') }}</button>
            <button class="btn btn-outline-secondary" type="submit" name="reset" value="1" formnovalidate onclick="return confirm(@js(__('rest_days.confirm_reset')))">{{ __('rest_days.reset') }}</button>
        </fieldset>
    </form>
</div></div>
<script>
    (function () {
        const form = document.querySelector('#payrollConditions form');
        const text = @js(__('rest_days.reward_example', ['days' => $settings->default_days]));
        const update = function () {
            const chosen = form.querySelector('[name="reward"]:checked')?.value;
            form.querySelectorAll('[data-reward-section]').forEach(function (section) { section.hidden = section.dataset.rewardSection !== chosen; });
            const day = 300 / (Number(form.elements.divisor.value) || 30);
            form.querySelector('[data-reward-example]').textContent = text.replace(':amount',
                '$' + (day * {{ (int) $settings->default_days }} * Number(form.elements.multiplier.value)).toFixed(2));
        };
        form.addEventListener('input', update);
        update();
    })();
    document.getElementById('addBonusRate').addEventListener('click', function () {
        const list = document.getElementById('bonusRates');
        const rows = list.querySelectorAll('[data-bonus-rate]');
        const row = rows[rows.length - 1].cloneNode(true);
        row.querySelectorAll('[name]').forEach(function (field) {
            field.name = field.name.replace(/\[\d+\]/, '[' + rows.length + ']');
            if (field.tagName === 'INPUT') field.value = '';
        });
        list.appendChild(row);
        row.querySelector('input').focus();
    });
</script>
