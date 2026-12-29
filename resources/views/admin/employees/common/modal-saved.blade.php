@extends('layouts.master')
@section('title', __('index.edit_user_detail'))
@section('main-content')
    <div class="alert alert-success m-3" role="alert" data-employee-modal-saved>
        {{ $message ?? __('message.update_user') }}
    </div>
@endsection
@section('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'success',
                    title: @json(__('index.success') ?? 'Success'),
                    text: @json($message ?? __('message.update_user')),
                    timer: 2000,
                    showConfirmButton: false
                });
            }
        });
    </script>
@endsection
