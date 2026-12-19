@extends('pro.layout')
@section('title', 'Mes créations · Espace Prokejem')
@push('head')
    <link rel="stylesheet" href="{{ asset('css/pro-creations.css') }}?v={{ filemtime(public_path('css/pro-creations.css')) }}">
@endpush

@section('content')
    <div class="studio-library">
        <header class="pro-content-header">
            <div>
                <h1>Mes créations</h1>
                <p class="mb-0">Retrouvez vos visuels et modifiez leurs calques. Seules les copies que vous publiez sont visibles sur Prokejem.</p>
            </div>
            <a href="{{ route('tools.photo-editor') }}" class="btn btn-pro-primary"><i class="fas fa-plus" aria-hidden="true"></i> Créer un visuel</a>
        </header>
        @if($projects->isNotEmpty())
            <div class="creation-grid">
                @foreach($projects as $project)
                    <article class="creation-card">
                        <a class="creation-thumb" href="{{ route('tools.photo-editor') }}#creation-{{ $project->id }}" aria-label="Modifier {{ $project->name }}">
                            <img src="data:image/jpeg;base64,{{ $project->thumbnail }}" alt="" loading="lazy">
                        </a>
                        <div class="creation-body">
                            <h2>{{ $project->name }}</h2>
                            <p>{{ $project->width }} × {{ $project->height }} px · {{ $project->layer_count }} {{ $project->layer_count > 1 ? 'calques' : 'calque' }}</p>
                            <small>Enregistré le {{ $project->updated_at->format('d/m/Y à H:i') }}</small>
                            <div class="creation-actions">
                                <a href="{{ route('tools.photo-editor') }}#creation-{{ $project->id }}"><i class="fas fa-pen" aria-hidden="true"></i> Modifier</a>
                                <a href="{{ route('tools.photo-editor') }}#publier-{{ $project->id }}"><i class="fas fa-share" aria-hidden="true"></i> Publier</a>
                            </div>
                            <details>
                                <summary>Supprimer le projet</summary>
                                <form action="{{ route('pro.creations.destroy', $project->id) }}" method="POST">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="revision" value="{{ $project->revision }}">
                                    <p>Les calques seront définitivement supprimés. Les images déjà publiées resteront en ligne.</p>
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Confirmer la suppression</button>
                                </form>
                            </details>
                        </div>
                    </article>
                @endforeach
            </div>
            {{ $projects->links() }}
        @else
            <section class="creation-empty">
                <i class="fas fa-layer-group" aria-hidden="true"></i>
                <h2>Votre premier visuel</h2>
                <p>Ouvrez une photo, partez d’une toile vierge ou choisissez un modèle. Utilisez « Enregistrer » dans l’éditeur pour le retrouver ici.</p>
                <a href="{{ route('tools.photo-editor') }}#social-title">Découvrir les modèles →</a>
            </section>
        @endif
    </div>
@endsection
