@php
    $timeFormat = \App\Helpers\AppHelper::check24HoursTimeAppSetting() ? 'H:i:s' : 'h:i A';
    $branchNames = $branches->pluck('name', 'id');
@endphp
<tbody>

@forelse($officeTimes as $value)
    <tr>
        <td class="text-center" data-directory-value="{{ $value->sort_order }}">{{ $value->sort_order ?? '—' }}</td>
        <td class="text-center" data-sort-value="{{ $value->getRawOriginal('opening_time') }}">
            {{ date($timeFormat, strtotime($value->getRawOriginal('opening_time'))) }}
        </td>
        <td class="text-center" data-sort-value="{{ $value->getRawOriginal('closing_time') }}">
            {{ date($timeFormat, strtotime($value->getRawOriginal('closing_time'))) }}
        </td>
        @php
            $durationMinutes = $value->durationMinutes();
            $durationHours = intdiv($durationMinutes, 60);
            $remainingMinutes = $durationMinutes % 60;
            $durationLabel = $remainingMinutes
                ? __('index.office_time_duration_hours_minutes', ['hours' => $durationHours, 'minutes' => $remainingMinutes])
                : __('index.office_time_duration_hours', ['hours' => $durationHours]);
        @endphp
        <td class="text-center" data-sort-value="{{ $durationMinutes }}" data-directory-value="{{ $durationLabel }}">
            {{ $durationLabel }}
        </td>
        <td class="text-center" data-directory-value="{{ ucfirst($value->shift) }}">
            <span>{{ ucfirst($value->shift) }}</span>
            @php
                $employeeCount = $employeeCounts[$value->id] ?? 0;
            @endphp
            <div>
                @if($employeeCount && (auth('admin')->check() || Gate::allows('list_employee')))
                    <a class="badge bg-primary bg-opacity-10 text-primary" data-open-office-time-action
                       title="{{ __('index.assigned_employees') }}"
                       href="{{ route('admin.office-times.show', ['office_time' => $value->id, 'view' => 'employees', 'branch_id' => $filters['branch_id']]) }}">
                        {{ trans_choice('index.office_time_employee_count', $employeeCount, ['count' => number_format($employeeCount)]) }}
                    </a>
                @else
                    <span class="small text-muted">{{ trans_choice('index.office_time_employee_count', $employeeCount, ['count' => number_format($employeeCount)]) }}</span>
                @endif
            </div>
        </td>
        <td class="text-center">{{ ucfirst($value->shift_type ?? '') }}</td>
        @php
            $branchName = $branchNames->get($value->branch_id, __('index.unassigned'));
            $otherBranches = $branchNames->only($savedBranchIds->get($value->id, []))
                ->except([$value->branch_id])->implode(', ');
            $allBranches = $value->branch_id && in_array((int) $value->office_time_schedule_id, $companyWideScheduleIds, true);
            $branchColumn = $allBranches ? __('index.all_branches') : ($otherBranches === '' ? $branchName : $branchName.', '.$otherBranches);
        @endphp
        <td class="text-center text-wrap" data-directory-value="{{ $branchColumn }}">
            @if(!$allBranches && $otherBranches !== '')
                <strong>{{ $branchName }}</strong>, {{ $otherBranches }}
            @else
                {{ $branchColumn }}
            @endif
        </td>
        <td class="text-center">{{removeSpecialChars($value->category)}}</td>

        <td class="text-center">
            <label class="switch">
                <input class="toggleStatus" href="{{route('admin.office-times.toggle-status',$value->id)}}"
                       type="checkbox" {{($value->is_active) == 1 ?'checked':''}}>
                <span class="slider round"></span>
            </label>
        </td>

        @canany(['show_office_time','edit_office_time','delete_office_time'])
            <td class="text-center">
                <ul class="d-flex list-unstyled mb-0 justify-content-center">
                    @can('edit_office_time')
                        <li class="me-2">
                            <a href="{{route('admin.office-times.edit',$value->id)}}" title="{{ __('index.edit') }}" data-open-office-time-action>
                                <i class="link-icon" data-feather="edit"></i>
                            </a>
                        </li>
                    @endcan

                    @can('show_office_time')
                        <li class="me-2">
                            <a href=""
                               id="showOfficeTimeDetail"
                               title="{{ __('index.show_detail') }}"
                               data-href="{{route('admin.office-times.show',$value->id)}}"
                               data-id="{{ $value->id }}">
                                <i class="link-icon" data-feather="eye"></i>
                            </a>
                        </li>
                    @endcan

                    @can('delete_office_time')
                        <li>
                            <a href="{{route('admin.office-times.delete',$value->id)}}" title="{{ __('index.delete') }}" data-open-office-time-action>
                                <i class="link-icon"  data-feather="delete"></i>
                            </a>
                        </li>
                    @endcan

                </ul>
            </td>
        @endcanany
    </tr>
@empty
    <tr>
        <td colspan="{{ Gate::any(['show_office_time', 'edit_office_time', 'delete_office_time']) ? 10 : 9 }}">
            <p class="text-center"><b>{{ __('index.no_records_found') }}</b></p>
        </td>
    </tr>
@endforelse

</tbody>
