@extends('layouts.master')

@section('title', __('index.office_time'))
@section('action', __('index.delete'))

@section('main-content')
    <section class="content">
        @include('admin.section.flash_message')
        @include('admin.officeTime.common.breadcrumb')

        <div class="card">
            <div class="card-body">
                <h5>{{ __('index.delete_office_time_confirm') }}</h5>
                <p>{{ $officeTime->shift }} ({{ $officeTime->opening_time }} – {{ $officeTime->closing_time }})</p>

                <form action="{{ route('admin.office-times.destroy', $officeTime->id) }}" method="post">
                    @csrf
                    @method('DELETE')
                    @if($officeTime->branch_id)
                        @include('admin.officeTime.common.branchSelection')
                    @else
                        <input type="hidden" name="schedule_version" value="{{ $scheduleVersion }}">
                    @endif

                    <div class="mt-3">
                        <button type="submit" class="btn btn-danger">{{ __('index.delete') }}</button>
                        <a class="btn btn-outline-secondary" href="{{ route('admin.office-times.index') }}">{{ __('index.cancel') }}</a>
                    </div>
                </form>
            </div>
        </div>
    </section>
@endsection
