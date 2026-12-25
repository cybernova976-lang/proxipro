<?php

namespace App\Http\Controllers;

use App\Models\ElectronicDocument as Document;
use App\Services\EInvoicing\FollowUp;
use App\Models\User;
use App\Services\DocumentAccess;
use App\Services\EInvoicing\Archive;
use App\Services\EInvoicing\Cii;
use App\Services\EInvoicing\DispatchChecklist;
use App\Services\EInvoicing\Exchange;
use App\Services\EInvoicing\PilotHealth;
use App\Services\EInvoicing\PartnerAccess;
use App\Services\EInvoicing\PartnerDirectory;
use App\Services\EInvoicing\PartnerGrants;
use App\Services\EInvoicing\PartnerVolume;
use App\Services\EInvoicing\Reporting;
use App\Services\EInvoicing\Routing;
use App\Services\EInvoicing\SuperPdp;
use App\Services\EInvoicing\TerritoryGuide;
use App\Support\CommercialIdentity;
use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class EInvoiceController extends Controller
{
    private function screen(User $user, string $view, array $data)
    {
        $partner = PartnerAccess::link($user);
        $sending = PartnerGrants::allows($user, $partner, 'send');
        $doc = $data['doc'] ?? null;
        if ($view === 'show' && $doc?->scope === 'member' && $doc->direction === 'out'
            && $doc->circuit === 'invoice' && $doc->state === 'prepared' && ! $doc->remote_id) {
            $review = $data['review'];
            if ($review && (! $partner || $review['link'] !== $partner->id || $review['company'] !== $partner->company_id
                || $review['digest'] !== $doc->digest || ! $sending)) {
                $data['review'] = null;
            }
            $data['checklist'] = DispatchChecklist::inspect($user, $doc, $partner, $data['review'], $sending);
        }

        return response()->view('pro.einvoices.'.$view, $data + [
            'ready' => PartnerGrants::allows($user, $partner, 'sync'), 'partner' => $partner,
            'sending' => $sending,
            'receiving' => PartnerGrants::allows($user, $partner, 'receive'),
            'checkedOnly' => PartnerAccess::verified($user, $partner),
            'readonly' => DocumentAccess::for($user)['readonly'], 'sandbox' => SuperPdp::enabled($user),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function own(Request $request, int $id): Document
    {
        return Document::where('user_id', $request->user()->id)->findOrFail($id);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $tab = $request->query('tab', 'prepare');
        abort_unless(in_array($tab, ['prepare', 'archive', 'inbox', 'demo', 'alerts'], true), 404);
        $all = Document::where('user_id', $user->id);
        $pending = $user->proInvoices()->whereNotNull('finalized_at')->whereNotIn('status', ['draft', 'cancelled'])
            ->whereNotIn('id', (clone $all)->where('scope', 'member')->where('direction', 'out')->whereNotNull('pro_invoice_id')->select('pro_invoice_id'));
        $queries = [
            'prepare' => $pending, 'archive' => (clone $all)->where('scope', 'member')->where('direction', 'out'),
            'inbox' => (clone $all)->where('direction', 'in')->where('scope', 'member'),
            'demo' => (clone $all)->where('scope', '!=', 'member'),
            'alerts' => (clone $all)->where('scope', 'member')->where(fn ($query) => PilotHealth::alerts($query)),
        ];
        $counts = array_map(fn ($query) => (clone $query)->count(), $queries);
        $box = $tab === 'inbox' ? \App\Services\EInvoicing\SupplierBox::page($user, $request) : null;
        $items = $box['items'] ?? $queries[$tab]->orderByDesc('id')->paginate(10, $tab === 'prepare' ? ['*'] : [
            'id', 'direction', 'scope', 'state', 'circuit', 'metadata', 'created_at', 'remote_id',
        ])->appends(['tab' => $tab]);
        $addresses = $request->session()->get('fx_addresses', []);

        $monthlyVolume = PartnerVolume::personal($user);

        return $this->screen($user, 'index', compact('tab', 'box', 'counts', 'items', 'addresses', 'monthlyVolume'));
    }

    public function simulator(Request $request)
    {
        return $this->screen($request->user(), 'simulator', []);
    }

    public function orientation(Request $request)
    {
        $fields = TerritoryGuide::fields();
        $choices = [];
        $result = null;
        if ($request->hasAny(array_keys($fields))) {
            foreach ($fields as $key => [, $options]) {
                $value = $request->query()[$key] ?? null;
                abort_unless(is_string($value) && isset($options[$value]), 422);
                $choices[$key] = $value;
            }
            $result = TerritoryGuide::explain($choices);
        }

        return $this->screen($request->user(), 'orientation', compact('fields', 'choices', 'result'));
    }

    public function prepare(Request $request, int $id, Cii $cii)
    {
        $user = $request->user();
        $invoice = $user->proInvoices()->findOrFail($id);
        $existing = Document::where('user_id', $user->id)->where('pro_invoice_id', $id)->first(['id']);
        if ($existing) {
            return to_route('pro.einvoices.show', $existing);
        }
        $data = $request->validate([
            'destination' => ['nullable', Rule::in(array_keys(CommercialIdentity::TERRITORIES))], 'public' => 'nullable|boolean',
            'operation' => ['nullable', Rule::in(array_keys(CommercialIdentity::TERRITORIES))],
        ]);
        $destination = $data['destination'] ?? null;
        $public = $request->boolean('public');
        $route = Routing::diagnose($invoice, $destination, $public, $data['operation'] ?? null);
        $problem = null;
        $rates = [];
        try {
            $rates = $cii->check($invoice);
        } catch (DomainException $e) {
            $problem = $e->getMessage();
        }

        $link = PartnerAccess::link($user);
        $entries = $route['route'] === 'invoice' && PartnerGrants::allows($user, $link, 'send')
            ? PartnerDirectory::choices($link, $invoice) : null;

        return $this->screen($user, 'prepare', compact('invoice', 'destination', 'public', 'route', 'problem', 'entries', 'rates'));
    }

    public function generate(Request $request, int $id, Archive $archive)
    {
        $data = $request->validate([
            'destination' => ['required', Rule::in(array_keys(CommercialIdentity::TERRITORIES))],
            'operation' => ['required', Rule::in(array_keys(CommercialIdentity::TERRITORIES))],
            'public' => 'nullable|boolean', 'address' => 'nullable|string|max:94',
            'country' => ['nullable', 'required_if:destination,other', Rule::in(array_keys(Routing::FOREIGN))],
            'tax_confirm' => 'accepted_if:destination,other',
        ]);

        return $this->attempt(function () use ($request, $data, $id, $archive) {
            $doc = $archive->member($request->user(), $id, $data['destination'], $request->boolean('public'), $data['address'] ?? null, $data['operation'], $data['country'] ?? null);

            return to_route('pro.einvoices.show', $doc)->with('success', 'Factur-X conservé dans votre espace. Aucun envoi externe.');
        });
    }

    public function directoryLookup(Request $request, Exchange $exchange)
    {
        $request->session()->forget('fx_addresses');

        return $this->attempt(function () use ($request, $exchange) {
            $addresses = $exchange->directory($request->user());
            $request->session()->put('fx_addresses', $addresses);

            return to_route('pro.einvoices.index', ['tab' => 'demo'])->with('success',
                $addresses ? 'Vérifiez l’adresse proposée avant de préparer la facture fictive.' : 'Aucune adresse active pour cette entreprise de test.');
        });
    }

    public function sample(Request $request, Archive $archive)
    {
        $data = $request->validate(['scenario' => 'required|in:sale,supplier,consumer', 'address' => 'nullable|string|max:94']);

        return $this->attempt(function () use ($request, $data, $archive) {
            $doc = $archive->sample($request->user(), $data['scenario'], $request->session()->get('fx_addresses', []), $data['address'] ?? null);

            return to_route('pro.einvoices.show', $doc);
        });
    }

    public function receive(Request $request, Exchange $exchange)
    {
        return $this->attempt(function () use ($request, $exchange) {
            $n = $exchange->receive($request->user());

            return to_route('pro.einvoices.index', ['tab' => 'demo'])->with('success', $n
                ? "$n document(s) de test reçu(s).".($n === 10 ? ' Relancez la relève pour la suite.' : '')
                : 'Aucun nouveau document sur le compte de test.');
        });
    }

    private function reporting(Request $request, Document $doc): array
    {
        if ($doc->scope !== 'member') {
            return $doc->metadata['reporting'] ?? [];
        }
        $invoice = $request->user()->proInvoices()->find($doc->pro_invoice_id);

        return $invoice ? Reporting::prepare($invoice, $doc->metadata['route']) : [];
    }

    public function show(Request $request, int $id)
    {
        $doc = $this->own($request, $id);
        $events = $doc->events()->latest('id')->paginate(15);
        $reporting = $this->reporting($request, $doc);
        $user = $request->user();
        $connected = SuperPdp::enabled($user) && $doc->scope === Archive::sandboxScope();
        $actions = $connected || $doc->scope === 'demo' ? Exchange::actions($doc) : [];

        $review = $request->session()->get('partner_review');
        $expired = $review && ($review['user'] ?? null) === $user->id && ($review['reference'] ?? null) === $doc->reference
            && ($review['until'] ?? 0) <= now()->timestamp;
        if (($review['user'] ?? null) !== $user->id || $review['reference'] !== $doc->reference || $expired) {
            $review = null;
        }

        $history = $doc->scope === 'member' ? FollowUp::history($user, $doc) : null;

        return $this->screen($user, 'show', compact('history', 'doc', 'events', 'reporting', 'connected', 'actions', 'review', 'expired'));
    }

    public function followUp(Request $request, int $id)
    {
        FollowUp::append($request->user(), $id, $request->validate([
            'state' => 'required|string|max:64', 'previous' => 'required|integer|min:0',
            'action' => ['required', Rule::in(array_keys(FollowUp::ACTIONS))], 'note' => 'nullable|string|max:600',
        ]));

        return redirect(route('pro.einvoices.show', $id).'#suivi-interne')->with('success', 'Suivi interne enregistré. Aucun message envoyé.');
    }

    public function act(Request $request, int $id, Exchange $exchange)
    {
        $doc = $this->own($request, $id);
        $data = $request->validate(['action' => 'required|string|max:15', 'reason' => 'nullable|string|max:25']);
        $action = $data['action'];

        return $this->attempt(function () use ($request, $doc, $exchange, $data, $action) {
            if ($action === 'refresh') {
                $exchange->refresh($request->user(), $doc);
            } else {
                $exchange->perform($request->user(), $doc, $action, $data['reason'] ?? null);
            }

            return to_route('pro.einvoices.show', $doc)->with('success', $doc->scope === 'demo'
                ? 'Simulation enregistrée. Aucun envoi externe.' : 'Journal du compte de test actualisé.');
        });
    }

    public function download(Request $request, int $id, string $file)
    {
        $doc = $this->own($request, $id);

        return $this->attempt(function () use ($request, $doc, $file) {
            $original = $doc->bytes();
            if ($file === 'original') {
                $content = $original;
                $extension = $doc->format;
            } elseif ($file === 'xml') {
                abort_unless($doc->xml, 404);
                $content = $doc->xml;
                if (! hash_equals($doc->metadata['xml_digest'], hash('sha256', $content))) {
                    throw new DomainException('Intégrité du fichier XML non confirmée.');
                }
                $extension = 'xml';
            } else {
                $data = $file === 'journal' ? [
                    'reference' => $doc->reference, 'source' => $doc->source(), 'sha256' => $doc->digest,
                    'events' => $doc->events()->orderBy('id')->get()->map(fn ($event) => [
                        'at' => $event->created_at, 'code' => $event->code, 'proof' => $event->proof,
                    ]),
                ] : $this->reporting($request, $doc);
                abort_unless($data, 404);
                $content = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $extension = 'json';
            }
            Archive::log($doc, 'download-'.Str::uuid(), 'download', ['file' => $file, 'sha256' => hash('sha256', $content)]);

            return response($content, 200, [
                'Content-Type' => $extension === 'pdf' ? 'application/pdf' : 'application/octet-stream',
                'Content-Disposition' => 'attachment; filename="prokejem-'.$doc->id.'-'.$file.'.'.$extension.'"',
                'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
            ]);
        });
    }

    private function attempt(callable $work)
    {
        try {
            return $work();
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        } catch (ConnectionException) {
            return back()->with('error', 'Plateforme de test indisponible. Vérifiez le journal avant de réessayer.');
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            return back()->with('error', 'Impossible de vérifier l’archive. Téléchargement bloqué.');
        }
    }
}
