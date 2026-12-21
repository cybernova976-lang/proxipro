@php
    $ready = $document->canDownload();
    $title = $document->toolKey() === 'deposit-invoice' ? 'Facture d’acompte' : ($invoice ? 'Facture' : 'Devis');
    $money = fn ($amount) => \App\Support\Money::eur($amount);
@endphp
<div class="commercial">
    <article class="card doc-result">
        <div class="doc-preview">
            {{-- A deliberately abbreviated preview. No PDF bytes, full document or export URL when locked. --}}
            <div class="doc-paper" aria-hidden="true">
                <div><b>{{ Str::limit($data['seller_name'], 24) }}</b><strong>{{ mb_strtoupper($title) }}</strong></div>
                <span>{{ $data['number'] ?? 'Numéro à l’émission' }}</span>
                <p>{{ \Illuminate\Support\Carbon::parse($data['date'])->format('d/m/Y') }}</p>
                <p>{{ Str::limit($data['client_name'], 36) }}</p>
                <b>{{ Str::limit($data['subject'], 55) }}</b>
                <div class="paper-table"><b>Désignation</b><b>Total HT</b></div>
                @foreach(array_slice($data['items'], 0, 4) as $line)
                    <div><span>{{ Str::limit($line['description'], 26) }}</span><b>{{ $money(\App\Support\DocumentTotals::lineTotal($line)) }}</b></div>
                @endforeach
                @if(count($data['items']) > 4)<p>…</p>@endif
                <div class="paper-total"><b>Total TTC</b><strong>{{ $money($data['total']) }}</strong></div>
                @unless($ready)<span class="paper-mark">APERÇU</span>@endunless
            </div>
            <small>Miniature simplifiée</small>
        </div>
        <div class="doc-status">
            <span class="category">{{ $title }} · {{ $data['number'] ?? 'Numéro à l’émission' }}</span>
            <h2 class="doc-result-title">{{ $ready ? ($invoice ? 'Votre facture est prête' : 'Votre devis est prêt') : ($invoice ? 'Aperçu de votre facture' : 'Aperçu de votre devis') }}</h2>
            @if(!empty($data['reference']))<small>Réf. {{ $data['reference'] }}</small>@endif
            <p>{{ $data['subject'] }}<br>{{ $data['client_name'] }}</p>
            <strong>Total TTC · {{ $money($data['total']) }}</strong>
            @if(!$invoice && ($data['deposit_percentage'] ?? 0) > 0)
                @php($depositTtc = \App\Support\DocumentTotals::depositTotal($data['items'], (float) ($data['tax_rate'] ?? 0), (float) $data['deposit_percentage']))
                <p>Acompte TTC · {{ $money($depositTtc) }}<br>Solde après acompte · {{ $money($data['total'] - $depositTtc) }}</p>
            @endif
            @if($ready)
                <p>Vous pouvez le télécharger à nouveau sans frais.</p>
                <a class="primary" href="{{ route('tool-documents.download', $document) }}">Télécharger {{ $invoice ? 'ma facture' : 'mon devis' }} en PDF</a>
                @guest
                    <small>Conservez cette adresse pour retrouver le PDF pendant {{ \App\Models\ToolDocument::DAYS }} jours dans ce navigateur.</small>
                    <form method="post" action="{{ route('tool-documents.continue', [$document, 'register']) }}">
                        @csrf
                        <button class="secondary" type="submit">Créer mon compte et garder ce PDF</button>
                        <button class="secondary" type="submit" formaction="{{ route('tool-documents.continue', [$document, 'login']) }}">Me connecter à mon espace pro</button>
                    </form>
                @else
                    @if(isset($data['automatic_number']) && $document->user_id)
                        @php($tracked = ($invoice ? auth()->user()->proInvoices() : auth()->user()->proQuotes())->where('tool_document_id', $document->id)->value('id'))
                        @if($tracked)
                            <a class="secondary" href="{{ route($invoice ? 'pro.invoices.show' : 'pro.quotes.show', $tracked) }}">Ouvrir le suivi dans mon espace pro</a>
                        @elseif($invoice || !($access['readonly'] ?? false))
                            <form method="post" action="{{ route('tool-documents.track', $document) }}">
                                @csrf
                                <button class="secondary" type="submit">{{ ($access['readonly'] ?? false) ? 'Suivre le règlement de cette facture remise au client' : 'Marquer comme envoyé et suivre '.($invoice ? 'le règlement' : 'la réponse') }}</button>
                                <small>À utiliser après remise au client. Aucun e-mail ne sera envoyé.</small>
                            </form>
                        @endif
                    @endif
                @endguest
            @else
                @if(session('error'))
                    <p class="doc-problems" role="alert">{{ session('error') }}</p>
                @elseif(request()->boolean('annule'))
                    <p role="status">Paiement annulé. Votre aperçu est toujours disponible.</p>
                @endif
                @guest
                    <p>Votre aperçu est prêt. Retrouvez-le dans votre espace pro et profitez de 7 jours gratuits sans carte bancaire si vous n’avez pas encore utilisé votre essai.</p>
                    <form method="post" action="{{ route('tool-documents.continue', [$document, 'register']) }}">
                        @csrf
                        <button class="primary" type="submit">M’inscrire et continuer</button>
                        <button class="secondary" type="submit" formaction="{{ route('tool-documents.continue', [$document, 'login']) }}">J’ai déjà un compte</button>
                    </form>
                @else
                    @if(in_array($access['state'], ['trial', 'premium']))
                        <form method="post" action="{{ route('tool-documents.activate', $document) }}">
                            @csrf
                            <button class="primary" type="submit">Valider et créer le PDF</button>
                        </form>
                    @endif
                @endguest
                @unless($access['readonly'] ?? false)
                    <a href="{{ route('tool-documents.edit', $document) }}">Modifier avant validation</a>
                @endunless
                @guest<small>Aperçu conservé {{ \App\Models\ToolDocument::DAYS }} jours sans compte.</small>@endguest
            @endif
        </div>
    </article>
    @if(!$ready && ($access['state'] ?? '') === 'available')
        @include('pro.partials.document-trial', ['issue' => $document])
    @elseif(($access['readonly'] ?? false) && !request()->routeIs('pro.dashboard'))
        @include('pro.partials.document-trial')
    @endif
    <div class="doc-next">
        @auth<a href="{{ route('pro.dashboard') }}">Mon tableau de bord</a>@endauth
        @unless($access['readonly'] ?? false)
        @if(!$invoice && $ready)
            <a rel="nofollow" href="{{ route('tools.quote-to-invoice', ['devis' => $document->id]) }}">Transformer ce devis en facture →</a>
        @endif
        <a href="{{ route('tools.'.$tool) }}">{{ $invoice ? 'Créer une autre facture' : 'Créer un autre devis' }} →</a>
        <a href="{{ route($invoice ? 'tools.create-quote' : 'tools.create-invoice') }}">{{ $invoice ? 'Créer un devis' : 'Créer une facture' }} →</a>
        @endunless
    </div>
</div>
