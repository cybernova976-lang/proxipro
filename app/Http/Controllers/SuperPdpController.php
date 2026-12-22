<?php

namespace App\Http\Controllers;

use App\Models\ElectronicDocument as Document;
use App\Services\DocumentAccess;
use App\Services\EInvoicing\PartnerAccess;
use App\Services\EInvoicing\PartnerDelivery;
use App\Services\EInvoicing\Routing;
use App\Support\CommercialIdentity;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class SuperPdpController extends Controller
{
    private const HOME = 'pro.einvoices.partner.index';

    public function __construct(private PartnerAccess $access, private PartnerDelivery $delivery) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $link = PartnerAccess::link($user);

        return response()->view('pro.einvoices.company', [
            'link' => $link, 'user' => $user, 'siren' => PartnerAccess::siren($user),
            'available' => PartnerAccess::enabled($user), 'ready' => PartnerAccess::ready($user, $link),
            'readonly' => DocumentAccess::for($user)['readonly'],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function start(Request $request)
    {
        $request->validate(['consent' => 'accepted', 'reception' => 'nullable|boolean']);

        return $this->attempt(fn () => redirect()->away($this->access->authorize($request, $request->boolean('reception'))));
    }

    public function callback(Request $request)
    {
        return $this->attempt(function () use ($request) {
            $link = $this->access->complete($request);

            return to_route(self::HOME)->with('success', $link->verified()
                ? 'Votre entreprise est reliée. Vous pouvez vérifier vos destinataires.'
                : 'Autorisation enregistrée. Consultez les vérifications en cours.');
        });
    }

    public function check(Request $request)
    {
        return $this->attempt(function () use ($request) {
            $this->access->inspect($request->user());

            return to_route(self::HOME)->with('success', 'Vérifications actualisées depuis SUPER PDP.');
        });
    }

    public function disconnect(Request $request)
    {
        $request->validate(['confirm' => 'accepted']);
        $request->session()->forget(['superpdp.authorize', 'partner_review']);

        return $this->attempt(function () use ($request) {
            $this->access->revoke($request->user());

            return to_route(self::HOME)->with('success', 'Accès révoqué. Vos copies sont conservées. Vos adresses de réception restent gérées chez SUPER PDP.');
        });
    }

    public function lookupRecipient(Request $request, int $id)
    {
        $invoice = $request->user()->proInvoices()->findOrFail($id);
        $territory = ['required', Rule::in(array_keys(CommercialIdentity::TERRITORIES))];
        $data = $request->validate(['destination' => $territory, 'operation' => $territory, 'public' => 'prohibited']);
        $target = route('pro.einvoices.prepare', ['id' => $id] + $data);

        return $this->attempt(function () use ($request, $invoice, $data, $target) {
            $route = Routing::diagnose($invoice, $data['destination'], false, $data['operation']);
            $this->delivery->lookup($request->user(), $invoice, $route);

            return redirect($target);
        }, $target);
    }

    private function own(Request $request, int $id): Document
    {
        return Document::where('user_id', $request->user()->id)->where('scope', 'member')->findOrFail($id);
    }

    public function review(Request $request, int $id)
    {
        $doc = $this->own($request, $id);
        $request->session()->forget('partner_review');

        return $this->attempt(function () use ($request, $doc) {
            $review = $this->delivery->review($request->user(), $doc);
            $request->session()->put('partner_review', $review + ['nonce' => Str::random(48)]);

            return to_route('pro.einvoices.show', $doc);
        }, route('pro.einvoices.show', $doc));
    }

    public function reroute(Request $request, int $id)
    {
        $doc = $this->own($request, $id);
        $data = $request->validate(['address' => 'required|string|max:94', 'confirm' => 'accepted']);

        return $this->attempt(function () use ($request, $doc, $data) {
            $new = $this->delivery->replaceAddress($request->user(), $doc, $data['address']);
            $request->session()->forget('partner_review');

            return to_route('pro.einvoices.show', $new)->with('success', 'Nouvelle copie préparée. L’ancienne reste consultable. Aucun envoi.');
        }, route('pro.einvoices.show', $doc));
    }

    public function send(Request $request, int $id)
    {
        $doc = $this->own($request, $id);
        $data = $request->validate(['confirm' => 'accepted', 'nonce' => 'required|string|size:48']);

        return $this->attempt(function () use ($request, $doc, $data) {
            $review = $request->session()->pull('partner_review');
            if (! $review || ! hash_equals($review['nonce'], $data['nonce'])) {
                throw new DomainException('Demande déjà traitée ou expirée. Consultez le journal.');
            }
            $this->delivery->send($request->user(), $doc, $review);

            return to_route('pro.einvoices.show', $doc)->with('success', 'Dépôt confirmé par SUPER PDP. La transmission au client reste à confirmer.');
        }, route('pro.einvoices.show', $doc));
    }

    public function reconcile(Request $request, int $id)
    {
        $doc = $this->own($request, $id);

        return $this->attempt(function () use ($request, $doc) {
            $this->delivery->reconcile($request->user(), $doc);

            return to_route('pro.einvoices.show', $doc)->with('success', 'Dépôt retrouvé chez SUPER PDP sans nouvel envoi.');
        }, route('pro.einvoices.show', $doc));
    }

    private function attempt(callable $work, ?string $target = null)
    {
        try {
            $response = $work();
        } catch (DomainException|ConnectionException|DecryptException $error) {
            $response = redirect($target ?? route(self::HOME))->with('error', $error instanceof DomainException
                ? $error->getMessage() : 'Contrôle impossible. Consultez l’état de la connexion et le journal avant de réessayer.');
        }

        return $response->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
