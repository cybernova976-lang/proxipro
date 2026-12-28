<p class="text-muted small">{{ $eventCount }} {{ $eventCount > 1 ? 'événements' : 'événement' }} · dernier événement par personne · heure de Mayotte
    @if(!$account)
        · {{ $loginBreakdown ? 'Hors compte principal' : 'Journal de sécurité, compte principal inclus' }}
    @endif
</p>
<ol class="security-events">
    @forelse($events as $group)
        <li>
            @include('admin.security.event', ['event' => $group->first()])
            @if($group->count() > 1)
                <details class="security-history">
                    <summary>{{ $group->count() - 1 }} {{ $group->count() > 2 ? 'événements précédents' : 'événement précédent' }}</summary>
                    <div class="security-history-rows">
                        @foreach($group->skip(1) as $previous)
                            @include('admin.security.event', ['event' => $previous, 'earlier' => true])
                        @endforeach
                    </div>
                </details>
            @endif
        </li>
    @empty
        <li class="text-muted">Aucun événement pour cette sélection.</li>
    @endforelse
</ol>
@if($events->hasPages())
    <div class="mt-3">{{ $events->onEachSide(1)->links('pagination::simple-bootstrap-5') }}</div>
@endif
