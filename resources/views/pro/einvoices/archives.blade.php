@extends('pro.einvoices.layout')
@section('topbar_title', 'Mes archives')
@section('workspace')
<div class="fx-head">
    <div><h1>Mes archives professionnelles</h1><p>Vos exports restent accessibles après la fin de l’essai ou de l’abonnement, tant que votre compte reste ouvert.</p></div>
    <a class="fx-btn alt" href="{{ route('pro.einvoices.purchases') }}">Dépenses fournisseurs</a>
</div>
<section class="fx-card fx-tint">
    <h2>Gardez une copie indépendante</h2>
    <p><strong>Avant de fermer votre compte</strong>, téléchargez les lots utiles et vérifiez que vous pouvez les ouvrir. Les ZIP ne sont pas chiffrés. Rangez-les dans un espace protégé et sauvegardé.</p>
    <details>
        <summary>Durée de conservation des factures</summary>
        <p>Pour une entreprise commerciale, gardez les pièces comptables au moins 10 ans à compter de la clôture de l’exercice. Conservez chaque original électronique dans son format d’origine, avec son XML. Les durées varient selon le document.</p>
        <a href="https://entreprendre.service-public.gouv.fr/vosdroits/F10029" target="_blank" rel="noopener noreferrer">Consulter les durées de conservation ↗</a>
    </details>
</section>
<section class="fx-card">
    <h2>Originaux et journaux</h2>
    <p>Factures électroniques et achats importés, avec leurs preuves et le XML disponible. Chaque lot contient jusqu’à cinq dossiers. Les essais sont exclus.</p>
    @forelse($batches as $index=>$batch)
        <div class="fx-actions">
            <div style="flex: 1 1 210px"><strong>Lot {{ $index+1 }} · {{ $batch->count() }} {{ $batch->count() === 1 ? 'pièce' : 'pièces' }}</strong>
            <small>{{ $batch->first()->created_at->format('d/m/Y') }} – {{ $batch->last()->created_at->format('d/m/Y') }} · Achats {{ $batch->where('direction','in')->count() }} · Ventes {{ $batch->where('direction','out')->count() }}</small></div>
            <a class="fx-btn alt" download href="{{ route('pro.einvoices.zip', $batch->first()->id) }}">Télécharger le lot {{ $index+1 }} (ZIP)</a>
        </div>
    @empty
        <p>Vos dossiers apparaîtront ici dès votre premier import, votre première réception ou votre première préparation Factur-X.</p>
    @endforelse
</section>
<section class="fx-card">
    <h2>Copies PDF</h2>
    <p>La première copie conservée de chaque document émis reste identique. Pour les anciens dossiers, le PDF peut être reconstitué. L’inventaire précise son origine. Les brouillons restent dans vos outils.</p>
    @foreach($groups as $kind => $lots)
        @if($lots->isNotEmpty())
            <h3>{{ \App\Services\ProfessionalArchive::CATEGORIES[$kind] }}</h3>
            @foreach($lots as $index => $lot)
                <div class="fx-actions">
                    <div style="flex: 1 1 210px"><strong>Lot {{ $index + 1 }} · {{ $lot->count() }} PDF</strong>
                        <div>Du {{ $lot->min('created_at')?->format('d/m/Y') }} au {{ $lot->max('created_at')?->format('d/m/Y') }}</div>
                    </div>
                    <a class="fx-btn alt" download href="{{ route('pro.einvoices.copies', [$kind, $lot->first()->id]) }}"
                       aria-label="Télécharger {{ \App\Services\ProfessionalArchive::CATEGORIES[$kind] }} lot {{ $index + 1 }}">Télécharger le lot {{ $index + 1 }} (ZIP)</a>
                </div>
            @endforeach
        @endif
    @endforeach
    @if(!collect($groups)->contains(fn ($lots) => $lots->isNotEmpty()))
        <p>Aucun PDF émis à récupérer pour le moment.</p>
    @else
        <p>Un document créé dans Outils puis suivi dans l’espace Pro peut figurer dans les deux lots. Comptabilisez sa référence une seule fois.</p>
    @endif
    <small>Chaque ZIP est rouvert et contrôlé avant le téléchargement. Le fichier SHA256.json contient les empreintes des fichiers.</small>
</section>
@if($uploads->isNotEmpty())
    <section class="fx-card">
        <h2>Justificatifs privés</h2>
        <p>Ces fichiers restent séparés des lots comptables.</p>
        @foreach($uploads as $file)
            <div class="fx-actions">
                <span style="flex: 1 1 210px; overflow-wrap: anywhere">{{ $file->title ?: $file->name }} · {{ $file->created_at?->format('d/m/Y') }}</span>
                <a class="fx-btn alt" download href="{{ route('pro.documents.download', $file->id) }}">Télécharger</a>
            </div>
        @endforeach
    </section>
@endif
@endsection
