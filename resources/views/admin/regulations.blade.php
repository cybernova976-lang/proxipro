@extends('admin.layouts.app')
@section('title', 'Veille réglementaire')
@push('page-styles')
    <link rel="stylesheet" href="{{ asset('css/admin-regulations.css') }}?v={{ filemtime(public_path('css/admin-regulations.css')) }}">
@endpush
@section('content')
@php
    use App\Models\RegulatoryEvent;
    $fmt = fn ($date) => $date?->copy()->timezone('Indian/Mayotte')->format('d/m/Y à H:i');
    $semester = fn ($period) => (str_ends_with($period, 'S1') ? '1er' : '2e').' semestre '.substr($period, 0, 4);
    $pct = fn ($rate) => RegulatoryEvent::percent($rate);
    $current = $rates[$periods[0]];
    $next = $rates[$periods[1]];
    $nextStarts = (str_ends_with($periods[1], 'S1') ? '1er janvier ' : '1er juillet ').substr($periods[1], 0, 4);
    $issues = $sources->filter(fn ($s) => $s->issue || $s->isLate())->count();
    $states = ['approved' => 'Validé', 'dismissed' => 'Écarté', 'superseded' => 'Remplacé', 'configured' => 'Taux initial',
        'incident' => 'Incident', 'recovered' => 'Rétabli', 'baseline' => 'Premier relevé'];
@endphp
<div class="rg">
    <header>
        <div class="rg-kicker">FRANCE · ADMINISTRATION</div>
        <h1>Veille réglementaire</h1>
        <p>Contrôle quotidien dès 6 h 20, heure de Mayotte. Vous décidez des suites à donner.</p>
    </header>
    <nav class="rg-tabs" aria-label="Veille réglementaire">
        @foreach(['suivi' => 'Suivi', 'examen' => 'À examiner', 'historique' => 'Historique'] as $key => $title)
            <a href="{{ route('admin.regulations.index', ['vue' => $key]) }}" @if($tab === $key) aria-current="page" @endif>
                {{ $title }}@if($key === 'examen') <span>{{ $pending->count() }}</span>@endif
            </a>
        @endforeach
    </nav>

    @if($tab === 'suivi')
        @if($pending->isNotEmpty())
            <a class="rg-notice" href="{{ route('admin.regulations.index', ['vue'=>'examen']) }}">
                {{ $pending->count() }} {{ $pending->count() > 1 ? 'changements à examiner' : 'changement à examiner' }}
                <i class="fas fa-arrow-right" aria-hidden="true"></i>
            </a>
        @endif
        <section class="rg-card rg-rates">
            <div class="rg-row">
                <h2>Pénalités de retard entre professionnels</h2>
                <span class="rg-tag {{ $current ? '' : 'rg-warn' }}">{{ $semester($periods[0]) }}</span>
            </div>
            @if($current)
                <div class="rg-values">
                    <div>Taux légal<strong>{{ $pct($current->rate) }}</strong></div>
                    <div>Minimum annuel<strong>{{ $pct(3 * $current->rate) }}</strong></div>
                </div>
                <a href="{{ $current->reference }}" target="_blank" rel="noopener noreferrer">Arrêté en vigueur sur Légifrance ↗</a>
            @else
                <p class="rg-notice">Taux du semestre à confirmer. Les nouvelles factures indiquent « trois fois le taux d’intérêt légal en vigueur » sans reprendre l’ancien pourcentage.</p>
            @endif
            <div class="rg-next">
                <i class="fas fa-calendar-days" aria-hidden="true"></i>
                <div><strong>À partir du {{ $nextStarts }}</strong>
                    @if($next)
                        <p>Taux validé de {{ $pct($next->rate) }}, soit un minimum de {{ $pct(3 * $next->rate) }}.</p>
                    @elseif($pending->where('period', $periods[1])->isNotEmpty())
                        <p><a href="{{ route('admin.regulations.index', ['vue'=>'examen']) }}">Une proposition attend votre validation →</a></p>
                    @else
                        <p>Aucun taux validé pour le prochain semestre. La veille continue.</p>
                    @endif
                </div>
            </div>
            <details @if($errors->any()) open @endif>
                <summary>Proposer un taux depuis le Journal officiel</summary>
                <p>Utilisez cette option si l’arrêté paraît avant le tableau de Service Public ou si un taux doit être corrigé. La proposition devra ensuite être validée.</p>
                <form action="{{ route('admin.regulations.propose') }}" method="post">
                    @csrf
                    <label>Semestre
                        <select name="period" required>
                            @foreach($periods as $period)
                                <option value="{{ $period }}" @selected(old('period', $current ? $periods[1] : $periods[0]) === $period)>{{ $semester($period) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Taux légal professionnel en % avant multiplication par trois
                        <input type="text" name="rate" inputmode="decimal" value="{{ old('rate') }}" required maxlength="5">
                    </label>
                    <label>Lien de l’arrêté sur Légifrance
                        <input type="url" name="reference" value="{{ old('reference') }}" required maxlength="512" placeholder="https://www.legifrance.gouv.fr/…">
                    </label>
                    <button class="rg-primary">Soumettre à validation</button>
                </form>
            </details>
        </section>

        <div class="rg-row rg-title">
            <h2>Sources suivies ({{ count($topics) }})</h2>
            <span class="rg-tag {{ $issues ? 'rg-warn' : '' }}">{{ $issues ? $issues.' à vérifier' : 'À jour' }}</span>
        </div>
        <p>Un changement de texte peut être une simple correction. Vérifiez la publication avant de décider. Les contrôles en échec sont relancés après trois heures.</p>
        <div class="rg-list">
        @foreach($topics as $topic => $spec)
            @php
                $source = $sources->get($topic);
                $late = ! $source || $source->isLate();
            @endphp
            <section class="rg-card">
                <div class="rg-row">
                    <span class="rg-publisher">{{ $spec['publisher'] }}</span>
                    <span class="rg-tag {{ $source?->issue || $late ? 'rg-warn' : '' }}">
                        {{ $source?->issue ? 'Indisponible' : ($late ? 'À vérifier' : 'Contrôlée') }}
                    </span>
                </div>
                <h3>{{ $spec['name'] }}</h3>
                <p>{{ $spec['impact'] }}</p>
                @if($source?->issue)<p class="rg-problem">{{ $source->issue }} Dernier essai le {{ $fmt($source->checked_at) }}.</p>@endif
                <p class="rg-time">{{ $source?->succeeded_at ? 'Dernier relevé le '.$fmt($source->succeeded_at) : 'Premier relevé en attente' }}</p>
                <div class="rg-row rg-actions">
                    <a href="{{ $spec['url'] }}" target="_blank" rel="noopener noreferrer">Voir la source ↗</a>
                    <form action="{{ route('admin.regulations.check', $topic) }}" method="post">
                        @csrf
                        <button aria-label="Vérifier maintenant · {{ $spec['name'] }}"><i class="fas fa-rotate" aria-hidden="true"></i> Vérifier</button>
                    </form>
                </div>
            </section>
        @endforeach
        </div>
    @elseif($tab === 'examen')
        <p>Seule la validation d’un taux modifie le minimum appliqué aux nouvelles factures du semestre concerné. Pour les autres sujets, consignez votre décision et les actions à prévoir.</p>
        @forelse($pending as $item)
            @php
                $spec = $topics[$item->topic];
                $active = $rates->get($item->period);
                $observed = $sources->get('interest')?->snapshot[$item->period] ?? null;
                $retry = (int) old('form_id') === $item->id;
            @endphp
            <section class="rg-card">
                <div class="rg-kicker">{{ $spec['publisher'] }} · {{ $fmt($item->created_at) }}</div>
                <h2>{{ $spec['name'] }} {{ $item->period ? '· '.$semester($item->period) : '' }}</h2>
                <p>{{ $item->summary }}</p>
                @if($item->period)
                    <div class="rg-values">
                        <div>Taux proposé<strong>{{ $pct($item->rate) }}</strong></div>
                        <div>Minimum annuel<strong>{{ $pct(3 * $item->rate) }}</strong></div>
                    </div>
                    @if($active)<p>La validation remplacera le taux de {{ $pct($active->rate) }} pour ce semestre.</p>@endif
                    @if($observed && $observed !== $item->rate)<p class="rg-problem">Écart avec Service Public qui indique {{ $pct($observed) }}. Contrôlez l’arrêté.</p>@endif
                @else
                    <p><strong>À vérifier</strong> · {{ $spec['impact'] }}</p>
                @endif
                <div class="rg-row">
                    <a href="{{ $spec['url'] }}" target="_blank" rel="noopener noreferrer">Consulter la source ↗</a>
                    @if($item->period)
                        <a href="{{ $item->reference ?: 'https://www.legifrance.gouv.fr/jorf/jo' }}" target="_blank" rel="noopener noreferrer">{{ $item->reference ? 'Lire l’arrêté' : 'Journal officiel' }} ↗</a>
                    @endif
                </div>
                <form action="{{ route('admin.regulations.decide', $item->id) }}" method="post">
                    @csrf
                    <input type="hidden" name="form_id" value="{{ $item->id }}">
                    @if($item->period && ! $item->reference)
                        <label>Lien de l’arrêté sur Légifrance pour valider le taux
                            <input name="reference" type="url" required maxlength="512" value="{{ $retry ? old('reference') : '' }}" placeholder="https://www.legifrance.gouv.fr/…">
                        </label>
                    @endif
                    <label>Note de suivi (obligatoire pour écarter)
                        <textarea name="note" rows="2" maxlength="600">{{ $retry ? old('note') : '' }}</textarea>
                    </label>
                    <label class="rg-check">
                        <input type="checkbox" name="confirmed" value="1" required>
                        {{ $item->period ? 'J’ai vérifié le semestre et le taux des créances professionnelles dans l’arrêté.' : 'J’ai examiné la publication et ses conséquences pour Prokejem.' }}
                    </label>
                    <div class="rg-row">
                        <button class="rg-primary" name="decision" value="approve">{{ $item->period ? 'Valider ce taux' : 'Valider l’examen' }}</button>
                        <button name="decision" value="dismiss" formnovalidate>Écarter</button>
                    </div>
                </form>
            </section>
        @empty
            <section class="rg-card"><h2>Aucun changement en attente</h2>
                <p>La prochaine modification détectée apparaîtra ici.</p>
                <a href="{{ route('admin.regulations.index') }}">Suivre les contrôles →</a>
            </section>
        @endforelse
    @else
        <form class="rg-row rg-filter" method="get" action="{{ route('admin.regulations.index') }}">
            <input type="hidden" name="vue" value="historique">
            <select name="theme" aria-label="Filtrer par sujet">
                <option value="">Tous les sujets</option>
                @foreach($topics as $topic => $spec)
                    <option value="{{ $topic }}" @selected($filter === $topic)>{{ $spec['name'] }}</option>
                @endforeach
            </select>
            <button type="submit">Filtrer</button>
        </form>
        @forelse($history as $item)
            <section class="rg-card rg-log">
                <div class="rg-row">
                    <h3>{{ $topics[$item->topic]['name'] }} {{ $item->period ? '· '.$semester($item->period) : '' }}</h3>
                    <span class="rg-tag {{ in_array($item->state, ['dismissed','incident','superseded']) ? 'rg-warn' : '' }}">{{ $states[$item->state] }}</span>
                </div>
                @if($item->rate)<strong>Taux légal {{ $pct($item->rate) }} · Minimum {{ $pct(3 * $item->rate) }}</strong>@endif
                <p>{{ $item->summary }}</p>
                @if($item->note)<p><strong>Décision</strong> · {{ $item->note }}</p>@endif
                <div class="rg-time">
                    {{ $item->state === 'configured' ? 'Import le' : 'Relevé le' }} {{ $fmt($item->created_at) }}
                    @if($item->reviewed_at)<div>Décision le {{ $fmt($item->reviewed_at) }} · Administrateur n° {{ $item->reviewer_id }}</div>@endif
                </div>
                <a href="{{ $item->reference ?: $topics[$item->topic]['url'] }}" target="_blank" rel="noopener noreferrer">{{ $item->reference ? 'Lire l’arrêté' : 'Voir la source' }} ↗</a>
            </section>
        @empty
            <p>Aucun événement enregistré pour ce sujet.</p>
        @endforelse
        {{ $history->links() }}
    @endif
</div>
@endsection
