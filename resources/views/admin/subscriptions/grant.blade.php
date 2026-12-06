@extends('admin.layouts.app')

@section('title', 'Accorder le Premium')

@section('content')
<h2 class="h4 mb-3">Accorder le Premium</h2>
<div class="card card-body">@include('admin.subscriptions.partials.grant-form')</div>
@endsection
