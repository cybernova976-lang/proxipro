@php
    $owner = auth()->user();
    $requests = \Illuminate\Support\Facades\DB::table('einvoice_approvals')->where('user_id', $owner->id)
        ->whereNull('trust_id')->where(function ($q) {
            $q->where(fn ($live) => $live->whereIn('state', ['approved','pending'])->where('expires_at', '>', now()))
                ->orWhere(fn ($recent) => $recent->whereIn('state', ['denied','withdrawn','failed'])->where('decided_at', '>', now()->subDay()));
        })->latest('id')->get()->map([\App\Services\EInvoicing\OperationApproval::class, 'describe']);
@endphp
@if($requests->isNotEmpty())
    <details class="fx-card" open>
        <summary><strong>Mes demandes de validation · {{ $requests->count() }}</strong></summary>
        <p>Une demande en attente ne déclenche aucun échange. Après accord, reprenez la même action dans l’heure.</p>
        @foreach($requests as $ticket)
            <p id="validation-{{ $ticket->id }}" style="scroll-margin-top:100px">N° {{ $ticket->id }} · {{ $ticket->title }}
                @if(isset($ticket->details['Dossier']))
                    · <a href="{{ route('pro.einvoices.show',$ticket->details['Dossier']) }}">{{ $ticket->details['Référence'] ?? 'Voir le dossier' }}</a>
                @endif
                · <strong>{{ $ticket->label }}</strong>
                @if($ticket->state === 'approved')
                    · avant {{ \Illuminate\Support\Carbon::parse($ticket->expires_at)->timezone('Europe/Paris')->format('H:i') }} (Paris)
                @endif
            </p>
        @endforeach
    </details>
@endif
