
@extends('layouts.master')

@if(request('office_time_modal') === '1')
    @section('embedded', '1')
@endif

@section('title',__('index.office_time'))

@section('action',__('index.edit'))

@section('button')
    <a href="{{ route('admin.office-times.index') }}" data-office-time-cancel>
        <button class="btn btn-sm btn-primary" ><i class="link-icon" data-feather="arrow-left"></i> {{ __('index.back') }}</button>
    </a>
@endsection

@section('main-content')

    <section class="content">

        @include('admin.section.flash_message')

        @unless(request('office_time_modal') === '1')
            @include('admin.officeTime.common.breadcrumb')
        @endunless

        <div class="card">
            <div class="card-body">
                <form class="forms-sample" action="{{route('admin.office-times.update',$officeTime->id)}}" enctype="multipart/form-data" method="post">
                    @method('PUT')
                    @csrf
                    @if(request('office_time_modal') === '1')
                        <input type="hidden" name="office_time_modal" value="1">
                    @endif
                    @include('admin.officeTime.common.form')
                </form>
            </div>
        </div>

    </section>
@endsection

@section('scripts')

    @include('admin.officeTime.common.scripts')
@endsection

