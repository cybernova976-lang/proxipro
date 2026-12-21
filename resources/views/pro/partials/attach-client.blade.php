@if($errors->any())
    <div role="alert" class="alert alert-danger">{{ $errors->first() }}
        @if($record->status === 'draft' && $record->isEditable())
            <a href="{{ route($record instanceof \App\Models\ProInvoice ? 'pro.invoices.edit' : 'pro.quotes.edit', $record) }}">Compléter le brouillon</a>
        @endif
    </div>
@endif
@if(!$record->pro_client_id && ($user->isProfessionnel() || $user->isServiceProvider()))
    <details class="pro-card my-3">
        <summary>Rattacher ce document à une fiche client</summary>
        <form class="mt-2" method="POST" action="{{ route('pro.clients.attach-document', [$record instanceof \App\Models\ProInvoice ? 'invoice' : 'quote', $record->id]) }}">
            @csrf
            <label for="document-client">Client du document · {{ $record->client_name }}</label>
            <select class="form-select" id="document-client" name="client_id">
                <option value="">Retrouver ou créer la fiche avec les coordonnées du document</option>
                @foreach($user->proClients()->orderBy('name')->get() as $contact)
                    <option value="{{ $contact->id }}">{{ $contact->name }} · {{ $contact->email ?: $contact->address }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-pro-primary mt-2">Rattacher sans modifier le PDF</button>
        </form>
    </details>
@endif
