@extends('pro.finance.layout')
@section('topbar_title','Justificatifs')
@section('finance')
<a href="{{ route('pro.accounts.index') }}">← Espace comptable</a>
<header class="fx-head">
    <div><h1>{{ $grant->owner->company_name ?: $grant->owner->name }}</h1>
        <p>Pièces du {{ $grant->from_date->format('d/m/Y') }} au {{ $grant->to_date->format('d/m/Y') }} · Lecture seule</p>
        <small>{{ $owner ? $grant->recipient.' · '.$grant->status() : 'Accès jusqu’au '.$grant->expires_at->format('d/m/Y') }}</small>
    </div>
    <a class="fx-btn alt" href="#questions">Questions ({{ $questions->total() }}) ↓</a>
</header>
@if($grant->scope==='both')
<nav class="fx-tabs" aria-label="Pièces partagées">
    @foreach(['purchases','sales'] as $side)
    <a href="{{ route('pro.accounts.show',[$grant,'kind'=>$side]) }}" @if($kind===$side) aria-current="page" @endif>{{ $grant::SCOPES[$side] }}</a>
    @endforeach
</nav>
@endif
<section class="fx-card">
    <h2>{{ $grant::SCOPES[$kind] }} · {{ $items->total() }}</h2>
    <small>{{ $kind==='sales'?'Copies PDF des ventes émises, hors brouillons.':'Originaux fournisseurs avec date d’émission. Les simulations sont exclues.' }}</small>
    @forelse($items as $item)
        <article class="fin-entry">
            <div class="fin-heading">
                <div><strong>{{ $item['party'] }}</strong><small>{{ $item['type'] }} · {{ $item['number'] }} · {{ $item['date'] }}</small></div>
                <strong>{{ str_replace('.',',',$item['total']) }} {{ $item['currency'] }}</strong>
                <a class="fx-btn alt" download href="{{ route('pro.accounts.download',[$grant,$kind,$item['id']]) }}">Télécharger<span class="visually-hidden"> {{ $item['number'] }}</span> ↓</a>
            </div>
            @unless($owner)
            <details><summary>Poser une question sur cette pièce</summary>
                <form class="fin-stack" method="post" action="{{ route('pro.accounts.ask',[$grant,$kind,$item['id']]) }}">
                    @csrf
                    <label>Précision ou correction souhaitée<textarea name="question" required maxlength="800"></textarea></label>
                    <button class="fx-btn">Envoyer à l’entreprise</button>
                </form>
            </details>
            @endunless
        </article>
    @empty
        <p>Aucune pièce dans cette période.</p>
    @endforelse
    {{ $items->links() }}
</section>
<section class="fx-card" id="questions">
    <h2>Questions sur les pièces</h2>
    @forelse($questions as $question)
        <article class="fin-entry">
            <small>{{ $grant::SCOPES[$question->kind] }} · {{ $question->created_at->format('d/m/Y') }}</small>
            <p>{{ $question->question }}</p>
            @if($question->answer)
                <div class="fin-detail"><b>Réponse de l’entreprise</b><p>{{ $question->answer }}</p></div>
            @elseif($owner && $grant->status()==='Accepté')
                <form class="fin-stack" method="post" action="{{ route('pro.accounts.answer',[$grant,$question]) }}">
                    @csrf
                    <label>Ma réponse<textarea name="answer" required maxlength="800"></textarea></label>
                    <button class="fx-btn alt">Répondre au comptable</button>
                </form>
            @else
                <span class="fin-tag">Sans réponse</span>
            @endif
        </article>
    @empty
        <p>Les questions et réponses sur les justificatifs apparaîtront ici.</p>
    @endforelse
    {{ $questions->fragment('questions')->links() }}
</section>
@endsection
