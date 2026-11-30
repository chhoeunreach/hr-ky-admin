@extends('layouts.master')

@if(request('office_time_modal') === '1')
    @section('embedded', '1')
@endif

@section('title', __('index.office_time'))
@section('action', __('index.assigned_employees'))

@section('main-content')
    <section class="content">
        @unless(request('office_time_modal') === '1')
            @include('admin.officeTime.common.breadcrumb')
            <a class="btn btn-sm btn-outline-secondary mb-3" href="{{ route('admin.office-times.index', ['branch_id' => $branchIds]) }}">
                {{ __('index.back') }}
            </a>
        @endunless

        <div class="card">
            <div class="card-header">
                <h6 class="mb-1">{{ $officeTime->scheduleLabel() }}</h6>
                <div class="small text-muted">
                    {{ trans_choice('index.office_time_employee_count', $employees->total(), ['count' => number_format($employees->total())]) }}
                </div>
            </div>
            <div class="table-responsive">
                @php
                    $branchNames = $branches->pluck('name', 'id');
                @endphp
                <table class="table mb-0">
                    <thead>
                    <tr>
                        <th scope="col">{{ __('index.employee_code') }}</th>
                        <th scope="col">{{ __('index.employee_name') }}</th>
                        <th scope="col">{{ __('index.branch') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($employees as $employee)
                        <tr>
                            <td>{{ $employee->employee_code ?: '—' }}</td>
                            <td>
                                @can('show_detail_employee')
                                    <a href="{{ route('admin.employees.show', $employee->id) }}" target="_top">{{ $employee->name }}</a>
                                @else
                                    {{ $employee->name }}
                                @endcan
                            </td>
                            <td>{{ $branchNames->get($employee->branch_id, '—') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-muted">{{ __('index.no_records_found') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($employees->hasPages())
                <div class="card-footer">{{ $employees->links() }}</div>
            @endif
        </div>
    </section>
@endsection
