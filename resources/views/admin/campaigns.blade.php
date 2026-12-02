@extends('admin.layouts.app')

@section('title', 'Campagnes de publicité')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1"><i class="fas fa-bullhorn text-primary me-2"></i>Campagnes de publicité</h1>
        <p class="text-muted mb-0">Ce que chaque campagne a rapporté, du {{ $start->format('d/m/Y') }} au {{ $end->format('d/m/Y') }}.</p>
    </div>
    <div class="btn-group" role="group" aria-label="Période analysée">
        @foreach([7 => '7 jours', 30 => '30 jours', 90 => '90 jours'] as $days => $label)
            <a href="{{ route('admin.campaigns', ['period' => $days]) }}"
               class="btn {{ $period === $days ? 'btn-primary' : 'btn-outline-primary' }}">{{ $label }}</a>
        @endforeach
    </div>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-0">
        @if($rows->isEmpty())
            <p class="text-muted m-0 p-4" data-campaigns-empty>Aucun visiteur n’est arrivé par une campagne sur cette période.</p>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0" data-campaigns-table>
                    <thead class="table-light">
                        <tr>
                            <th scope="col" class="ps-4">Campagne</th>
                            <th scope="col">Mot-clé</th>
                            <th scope="col" class="text-end">Visites</th>
                            <th scope="col" class="text-end">Inscriptions particuliers</th>
                            <th scope="col" class="text-end">Inscriptions prestataires</th>
                            <th scope="col" class="text-end pe-4">Demandes publiées</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $row)
                            <tr>
                                <td class="ps-4">
                                    <strong>{{ $row['campaign'] !== '' ? $row['campaign'] : 'Sans nom' }}</strong>
                                    <div class="small text-muted">{{ $row['source'] }}{{ $row['medium'] !== '' ? ' · '.$row['medium'] : '' }}</div>
                                </td>
                                <td>{{ $row['term'] !== '' ? $row['term'] : '—' }}</td>
                                <td class="text-end">{{ number_format($row['visits'], 0, ',', ' ') }}</td>
                                <td class="text-end">{{ number_format($row['signup_clients'], 0, ',', ' ') }}</td>
                                <td class="text-end">{{ number_format($row['signup_providers'], 0, ',', ' ') }}</td>
                                <td class="text-end pe-4">{{ number_format($row['demands'], 0, ',', ' ') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="table-light fw-bold">
                        <tr>
                            <td class="ps-4" colspan="2">Total</td>
                            <td class="text-end"><span class="d-md-none fw-normal text-muted">Visites : </span>{{ number_format($totals['visits'], 0, ',', ' ') }}</td>
                            <td class="text-end"><span class="d-md-none fw-normal text-muted">Inscriptions particuliers : </span>{{ number_format($totals['signup_clients'], 0, ',', ' ') }}</td>
                            <td class="text-end"><span class="d-md-none fw-normal text-muted">Inscriptions prestataires : </span>{{ number_format($totals['signup_providers'], 0, ',', ' ') }}</td>
                            <td class="text-end pe-4"><span class="d-md-none fw-normal text-muted">Demandes publiées : </span>{{ number_format($totals['demands'], 0, ',', ' ') }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </div>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <h2 class="h5 fw-bold mb-1">Adresses à coller dans vos annonces</h2>
        <p class="small text-muted mb-3">Dans Google Ads, collez l’adresse dans « URL finale ». Chaque campagne apparaîtra dans le tableau dès sa première visite.</p>
        @foreach($links as $link)
            <label class="form-label small fw-semibold mb-1" for="{{ $link['id'] }}">{{ $link['label'] }}</label>
            <div class="input-group mb-3">
                <input type="text" class="form-control" id="{{ $link['id'] }}" value="{{ $link['url'] }}" readonly>
                <button type="button" class="btn btn-outline-primary" data-pk-copy="#{{ $link['id'] }}" data-pk-copied="Copié">Copier</button>
            </div>
        @endforeach
    </div>
</div>

<div class="alert alert-info border-0 shadow-sm mb-0">
    <strong>Comment c’est compté.</strong>
    Une visite est comptée quand un visiteur arrive par un lien d’annonce ; une inscription ou une demande l’est si elle a lieu pendant cette même visite.
    Quelqu’un qui revient un autre jour pour s’inscrire n’est pas rattaché à la campagne : les nombres réels peuvent donc être plus élevés.
    Les robots ne sont pas comptés. Aucun compte, aucune adresse IP et aucun identifiant de clic n’est conservé.
</div>

<script defer src="{{ asset('js/copy-field.js') }}?v={{ @filemtime(public_path('js/copy-field.js')) ?: 1 }}"></script>
@endsection
