@extends('tools.layout')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/document-trial.css') }}?v={{ filemtime(public_path('css/document-trial.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/commercial-documents.css') }}?v={{ filemtime(public_path('css/commercial-documents.css')) }}">
@endpush

@section('content')
    @include('tools.document-preview')
@endsection
