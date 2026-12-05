@extends('layouts.master')

@section('title', 'បង្កើតសំណើបុគ្គលិក និងថវិកាថ្មី')
@section('action', 'បង្កើតសំណើថ្មី')

@section('button')
    <a href="{{ route('admin.staff-requests.index') }}" class="btn btn-sm btn-outline-secondary">
        <i class="link-icon" data-feather="arrow-left"></i> ត្រឡប់ទៅបញ្ជី
    </a>
@endsection

@section('main-content')
    <section class="content">
        @include('admin.section.flash_message')

        <nav class="page-breadcrumb d-flex align-items-center justify-content-between mb-3">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ __('index.dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.staff-requests.index') }}">បែបបទស្នើសុំបុគ្គលិក និងថវិកា</a></li>
                <li class="breadcrumb-item active" aria-current="page">បង្កើតសំណើថ្មី</li>
            </ol>
            @yield('button')
        </nav>

        <form action="{{ route('admin.staff-requests.store') }}" method="POST" enctype="multipart/form-data">
            @csrf
            @include('admin.staffRequest.common.form')
        </form>
    </section>
@endsection
