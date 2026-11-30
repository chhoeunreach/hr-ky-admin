@extends('layouts.master')

@if(request('office_time_modal') === '1')
    @section('embedded', '1')
@endif

@section('title', __('index.office_time'))
@section('action', __('index.delete'))

@section('main-content')
    <section class="content">
        @include('admin.section.flash_message')
        @unless(request('office_time_modal') === '1')
            @include('admin.officeTime.common.breadcrumb')
        @endunless

        <div class="card">
            <div class="card-body">
                <h5>{{ __('index.delete_office_time_confirm') }}</h5>
                <p>{{ $officeTime->shift }} ({{ $officeTime->opening_time }} – {{ $officeTime->closing_time }})</p>

                <form id="office-time-delete-form" action="{{ route('admin.office-times.destroy', $officeTime->id) }}" method="post">
                    @csrf
                    @method('DELETE')
                    @if(request('office_time_modal') === '1')
                        <input type="hidden" name="office_time_modal" value="1">
                    @endif
                    @if($officeTime->branch_id)
                        @include('admin.officeTime.common.branchSelection', ['branchSelectionHelp' => __('index.office_time_matching_branches')])
                    @else
                        <input type="hidden" name="schedule_version" value="{{ $scheduleVersion }}">
                    @endif

                    @foreach($linkedTargets->keys() as $branchKey)
                        @php
                            $branchName = $branches->find($branchKey)?->name;
                            $options = $officeTime->branch_id ? $replacements->where('branch_id', $branchKey) : $replacements;
                            $selectedReplacement = old("replacement_ids.$branchKey", $options->count() === 1 ? $options->first()->id : null);
                        @endphp
                        <fieldset class="mt-3" data-replacement-branch="{{ $branchKey }}">
                            <label class="form-label" for="office-time-replacement-{{ $branchKey }}">
                                {{ __('index.office_time_replacement') }}{{ $branchName ? ' (' . $branchName . ')' : '' }}
                            </label>
                            <p class="form-text mt-0">{{ __('index.office_time_replacement_help') }}</p>
                            <select class="form-select" id="office-time-replacement-{{ $branchKey }}" name="replacement_ids[{{ $branchKey }}]">
                                <option value="">{{ __('index.select_office_time') }}</option>
                                @foreach($options as $replacement)
                                    <option value="{{ $replacement->id }}" @selected($selectedReplacement == $replacement->id)>
                                        {{ $replacement->shift }} ({{ $replacement->opening_time }} – {{ $replacement->closing_time }})
                                        @if(!$officeTime->branch_id && $replacement->branch_id)
                                            — {{ $branches->find($replacement->branch_id)?->name }}
                                        @endif
                                    </option>
                                @endforeach
                            </select>
                            @if($options->isEmpty())
                                <p class="form-text text-danger mb-0">{{ __('index.office_time_replacement_unavailable') }}</p>
                            @endif
                        </fieldset>
                    @endforeach

                    <div class="mt-3">
                        <button type="submit" class="btn btn-danger">{{ __('index.delete') }}</button>
                        <a class="btn btn-outline-secondary" data-office-time-cancel href="{{ route('admin.office-times.index') }}">{{ __('index.cancel') }}</a>
                    </div>
                </form>
            </div>
        </div>
    </section>
@endsection

@section('scripts')
    @if($linkedTargets->isNotEmpty())
        <script>
            $(function () {
                const form = document.getElementById('office-time-delete-form');
                const groups = form.querySelectorAll('[data-replacement-branch]');
                const updateReplacements = () => {
                    groups.forEach(group => {
                        const branch = document.getElementById('office-time-branch-' + group.dataset.replacementBranch);
                        const selected = !branch || branch.checked;
                        const select = group.querySelector('select');
                        group.hidden = !selected;
                        select.disabled = !selected;
                        select.required = selected;
                    });
                };

                form.addEventListener('change', updateReplacements);
                updateReplacements();

                $(form).find('[data-replacement-branch] select').filter(function () {
                    return this.options.length > 1;
                }).select2({
                    width: '100%',
                    placeholder: @json(__('index.select_office_time')),
                    minimumResultsForSearch: 0,
                    language: {
                        noResults: () => @json(__('index.no_records_found')),
                    },
                });
            });
        </script>
    @endif
@endsection
