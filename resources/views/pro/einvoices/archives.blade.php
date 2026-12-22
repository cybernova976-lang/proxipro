@extends('pro.einvoices.layout')
@section('topbar_title', 'Mes originaux')
@section('workspace')
<div class="fx-head">
    <div><h1>Originaux et journaux</h1><p>Récupérez vos achats, vos Factur-X et les preuves associées, même après l’essai.</p></div>
    <a class="fx-btn alt" href="{{ route('pro.einvoices.purchases') }}">Dépenses fournisseurs</a>
</div>
<section class="fx-card fx-tint">
    <h2>Conserver ses justificatifs</h2>
    <p>Pour une entreprise commerciale, conservez vos pièces comptables pendant au moins 10 ans à partir de la clôture de l’exercice. Gardez les originaux électroniques dans leur format d’origine, y compris les fichiers XML.</p>
    <p>Ces copies ZIP ne sont pas chiffrées. Rangez-les dans un espace protégé, sauvegardé et réservé aux personnes autorisées. Le téléchargement seul ne garantit pas la conservation réglementaire.</p>
    <a href="https://entreprendre.service-public.gouv.fr/vosdroits/F37169" target="_blank" rel="noopener noreferrer">Consulter les durées de conservation ↗</a>
</section>
<section class="fx-card">
    <h2>Mes dossiers de facturation électronique</h2>
    <p>Chaque lot réunit jusqu’à cinq pièces avec leurs journaux et un inventaire SHA-256. Avant le téléchargement, Prokejem rouvre le ZIP et contrôle chaque fichier. Les essais sont exclus. Téléchargez les autres factures depuis « Mes factures ».</p>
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
@endsection
