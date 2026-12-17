@extends('admin.privacyPolicy.layout')

@section('title', $pageTitle . ' – ' . $appName)
@section('page_title', $pageTitle)

@section('content')
    <div class="policy-body">
        {!! $privacyPolicy->description !!}
    </div>
@endsection
