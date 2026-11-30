@php
    $selectedBranches = session()->hasOldInput()
        ? (array) old('branch_ids', [])
        : ($initialBranchIds ?? [$officeTime->branch_id ?? auth()->user()?->branch_id ?? ($branch->count() === 1 ? $branch->first()->id : null)]);
@endphp

@isset($scheduleVersion)
    <input type="hidden" name="schedule_version" value="{{ $scheduleVersion }}">
@else
    <input type="hidden" name="select_branches" value="1">
@endisset
<fieldset id="office-time-branches">
    <legend class="form-label fs-6 mb-1">{{ __('index.branch') }}</legend>
    @if(isset($branchSelectionHelp))
        <p class="form-text mt-0">{{ $branchSelectionHelp }}</p>
    @endif
    @if($branch->isNotEmpty())
        <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" id="office-time-select-all"
                   @if($submitSelectAll ?? false) name="select_all_branches" value="1" @endif
                   @checked($branch->every(fn ($value) => in_array($value->id, $selectedBranches)))>
            <label class="form-check-label fw-semibold" for="office-time-select-all">{{ __('index.select_all') }}</label>
            @if($submitSelectAll ?? false)
                <div class="form-text">{{ __('index.office_time_all_branches_help') }}</div>
            @endif
        </div>
    @endif
    @foreach($branch as $value)
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="branch_ids[]"
                   id="office-time-branch-{{ $value->id }}" value="{{ $value->id }}"
                   @checked(in_array($value->id, $selectedBranches))>
            <label class="form-check-label" for="office-time-branch-{{ $value->id }}">{{ $value->name }}</label>
        </div>
    @endforeach
</fieldset>

@if($branch->isNotEmpty())
    <script>
        (() => {
            const fieldset = document.getElementById('office-time-branches');
            const selectAll = document.getElementById('office-time-select-all');
            const branches = Array.from(fieldset.querySelectorAll('[name="branch_ids[]"]'));

            const updateSelectAll = () => {
                const checked = branches.filter(branch => branch.checked).length;
                selectAll.checked = checked === branches.length;
                selectAll.indeterminate = checked > 0 && checked < branches.length;
            };

            selectAll.addEventListener('change', () => {
                branches.forEach(branch => { branch.checked = selectAll.checked; });
                updateSelectAll();
            });
            branches.forEach(branch => branch.addEventListener('change', updateSelectAll));
            updateSelectAll();
        })();
    </script>
@endif
