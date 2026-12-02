@extends('layouts.app')

@section('title', $page['title'])
@section('meta_description', $page['description'])

@push('styles')
<link rel="stylesheet" href="{{ asset('css/services.css') }}?v={{ @filemtime(public_path('css/services.css')) ?: 1 }}">
<link rel="stylesheet" href="{{ asset('css/landing-alternative.css') }}?v={{ @filemtime(public_path('css/landing-alternative.css')) ?: 1 }}">
@endpush

@section('content')
<main class="pk-svc pk-alt" data-landing="{{ $audience }}">
    <div class="pk-svc__shell">
        <header class="pk-svc-hero">
            <div class="pk-svc-hero__text">
                <h1>{{ $page['heading'] }}</h1>
                <p>{{ $page['intro'] }}</p>
            </div>
            <div class="pk-svc-hero__actions">
                <a class="pk-svc-btn" href="{{ $ctaUrl }}" rel="nofollow">{{ $page['cta']['label'] }}</a>
                <p class="pk-svc-aside">{{ $page['aside']['text'] }} <a href="{{ route(...$page['aside']['route']) }}">{{ $page['aside']['label'] }}</a></p>
            </div>
        </header>

        <section class="pk-svc-section" aria-labelledby="pkAltPoints">
            <h2 id="pkAltPoints" class="pk-svc-title">{{ $page['pointsTitle'] }}</h2>
            <ul class="pk-alt-points">
                @foreach($page['points'] as $point)
                    <li>
                        <span class="pk-alt-points__icon" aria-hidden="true"><i class="{{ $point['icon'] }}"></i></span>
                        <strong>{{ $point['title'] }}</strong>
                        <p>{{ $point['text'] }}</p>
                    </li>
                @endforeach
            </ul>
        </section>

        @include('services.partials.steps')

        @if(! empty($categories))
            <section class="pk-svc-section" aria-labelledby="pkAltCategories">
                <h2 id="pkAltCategories" class="pk-svc-title">Les services proposés</h2>
                <div class="pk-svc-chips">
                    @foreach($categories as $category)
                        <a class="pk-svc-chip" href="{{ route('services.category', $category['slug']) }}">{{ $category['name'] }}</a>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="pk-svc-section" aria-labelledby="pkAltFaq">
            <h2 id="pkAltFaq" class="pk-svc-title">Avant de commencer</h2>
            <div class="pk-alt-faq">
                @foreach($page['faq'] as $item)
                    <details>
                        <summary>{{ $item['q'] }}</summary>
                        <p>
                            {{ $item['a'] }}
                            @isset($item['link'])
                                <a href="{{ route(...$item['link']['route']) }}">{{ $item['link']['label'] }}</a>
                            @endisset
                        </p>
                    </details>
                @endforeach
            </div>
        </section>

        <p class="pk-alt-end">
            <a href="{{ $ctaUrl }}" rel="nofollow">{{ $page['cta']['label'] }} <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        </p>
    </div>
</main>
@endsection
