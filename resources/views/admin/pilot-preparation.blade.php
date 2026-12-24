@extends('admin.layouts.app')
@section('title','Préparer un pilote')
@section('content')
<div class="container py-3">
    <a href="{{ route('admin.einvoices') }}">← Facturation électronique</a>
    <h1 class="h3 fw-bold mt-3">Préparer un autre pilote</h1>
    <p>Lecture seule. Aucun compte créé, aucune invitation, aucune connexion à SUPER PDP.</p>
    <div class="row g-3">
        <div class="col-lg-5">
            <section class="card p-3">
                <h2 class="h5">Identifier l’établissement</h2>
                <form action="{{ route('admin.einvoices.preparation') }}#diagnostic" method="post">
                    @csrf
                    <label class="form-label" for="candidate">SIRET français · 14 chiffres</label>
                    <input class="form-control" id="candidate" name="siret" inputmode="numeric" value="{{ $siret }}" required maxlength="24">
                    <p class="form-text">Seul le numéro est envoyé à l’Annuaire des entreprises. La comparaison avec les comptes reste privée.</p>
                    <button class="btn btn-primary" type="submit">Vérifier la préparation</button>
                </form>
            </section>
        </div>
        <div class="col-lg-7">
            <section id="diagnostic" class="card p-3 text-break" tabindex="-1">
                @if(!$report)
                    <h2 class="h5">Ce que vous pourrez vérifier</h2>
                    <p>Le statut de l’établissement, la forme juridique et l’existence d’un profil distinct du compte administrateur.</p>
                @elseif($report['status'] !== 'active')
                    <h2 class="h5">Vérification suspendue</h2>
                    <p class="alert alert-warning">{{ match($report['status']) {
                        'invalid' => 'Vérifiez les 14 chiffres du SIRET.',
                        'unavailable' => 'Annuaire momentanément indisponible. Réessayez plus tard.',
                        'closed' => 'Établissement ou entreprise fermé. Vérifiez le SIRET en activité.',
                        default => 'Établissement non confirmé ou données non diffusées. Vérifiez l’avis Sirene.',
                    } }}</p>
                @else
                    <h2 class="h5">{{ $report['name'] }}</h2>
                    <p>Établissement actif · {{ $report['legal'] }}</p>
                    <p class="alert alert-info">{{ $report['next'] }}</p>
                    @if($report['admin'])
                        <p><strong>Compte administrateur exclu du pilote.</strong> Ses accès restent inchangés.</p>
                        @if($report['admin_discrepancy'])<p>La catégorie du profil administrateur diffère de celle du registre. Ne recopiez pas cette catégorie dans le nouveau profil.</p>@endif
                    @endif
                    @if($report['ei'])<p>Le registre confirme une entreprise individuelle. Le régime micro doit être confirmé séparément.</p>@endif
                    <ul>
                        <li>Espace professionnel distinct et confirmé · {{ $report['separate'] ? 'Repéré' : 'À vérifier' }}</li>
                        <li>Forme juridique du profil distinct · {{ $report['aligned'] ? 'Cohérente' : 'À confirmer' }}</li>
                        <li>Liaison existante pour le SIREN · {{ $report['connected'] ? 'Repérée' : 'Aucune détectée' }}</li>
                        @if($report['check'])
                            <li>Vérification de l’entreprise · {{ $report['check']['verified'] ? 'Confirmée' : 'En attente' }}</li>
                            <li>Identifiants des deux liaisons distincts · {{ $report['check']['isolated'] ? 'Confirmés' : 'À contrôler' }}</li>
                            <li>Limitation du compte à la vérification · {{ $report['check']['limited'] ? 'Confirmée' : 'À contrôler après activation' }}</li>
                        @endif
                    </ul>
                @endif
                <h2 class="h5">Avant tout raccordement</h2>
                <ol class="mb-0">
                    <li>Vérifier l’identité et le pouvoir du représentant sur un compte professionnel sans rôle administrateur.</li>
                    <li>Obtenir son accord explicite pour les droits demandés par la plateforme.</li>
                    <li>Limiter le pilote à la vérification, puis décider séparément de toute ouverture des échanges.</li>
                </ol>
            </section>
        </div>
    </div>
</div>
@endsection
