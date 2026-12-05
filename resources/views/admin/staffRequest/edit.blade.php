@extends('layouts.master')

@section('title', 'កែប្រែសំណើ ' . $staffRequest->request_number)
@section('action', 'កែប្រែសំណើ')

@section('button')
    <div class="d-flex gap-2">
        <a href="{{ route('admin.staff-requests.show', $staffRequest->id) }}" class="btn btn-sm btn-outline-primary">
            <i class="link-icon" data-feather="eye"></i> មើលលម្អិត
        </a>
        <a href="{{ route('admin.staff-requests.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="link-icon" data-feather="arrow-left"></i> ត្រឡប់ទៅបញ្ជី
        </a>
    </div>
@endsection

@section('main-content')
    <section class="content">
        @include('admin.section.flash_message')

        <nav class="page-breadcrumb d-flex align-items-center justify-content-between mb-3">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ __('index.dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.staff-requests.index') }}">បែបបទស្នើសុំបុគ្គលិក និងថវិកា</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ $staffRequest->request_number }}</li>
            </ol>
            @yield('button')
        </nav>

        <form action="{{ route('admin.staff-requests.update', $staffRequest->id) }}" method="POST" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            @include('admin.staffRequest.common.form')
        </form>
    </section>
@endsection
