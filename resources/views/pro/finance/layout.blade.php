@extends('pro.layout')
@section('title','Finances · Espace Prokejem')
@push('head')
<link rel="stylesheet" href="{{ asset('css/pro-einvoices.css') }}?v={{ filemtime(public_path('css/pro-einvoices.css')) }}">
<link rel="stylesheet" href="{{ asset('css/pro-finance.css') }}?v={{ filemtime(public_path('css/pro-finance.css')) }}">
@endpush
@section('content')
<div class="fx finance">
    @include('pro.finance.tabs')
    @yield('finance')
</div>
@endsection
