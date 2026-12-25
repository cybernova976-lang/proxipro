<?php

namespace App\Http\Controllers;

use App\Models\ElectronicDocument as Document;
use App\Services\DocumentAccess;
use App\Services\EInvoicing\PartnerAccess;
use App\Services\EInvoicing\PartnerCommerce;
use App\Services\EInvoicing\PartnerDelivery;
use App\Services\EInvoicing\PartnerGrants;
use App\Services\EInvoicing\PartnerVolume;
use App\Services\EInvoicing\PartnerInbox;
use App\Services\EInvoicing\PartnerOnboarding;
use App\Services\EInvoicing\PartnerReporting;
use App\Services\EInvoicing\PartnerSync;
use App\Services\EInvoicing\PilotExchangeCheck;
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

    public function alerts(Request $request)
    {
        $user = $request->user();
        abort_unless($user->is_active && ! $user->isAdmin() && $user->email_verified_at, 403);
        $data = $request->only(['action', 'push', 'code']);
        if (validator($data, ['action' => 'required|in:request,verify,email,push',
            'push' => 'sometimes|boolean', 'code' => 'required_if:action,verify|digits:6'])->fails()) {
            return back()->with('error', 'Vérifiez votre choix et le code à six chiffres.');
        }
        try {
            $message = \App\Services\EInvoicing\InvoiceContacts::update($user, $data);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return to_route(self::HOME)->withFragment('alertes')->with('success', $message);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $link = PartnerAccess::link($user);
        $plan = DocumentAccess::for($user);
        $commercial = PartnerCommerce::access($user);
        $monthlyVolume = PartnerVolume::personal($user);
        $available = PartnerAccess::enabled($user);
        $publisher = PartnerAccess::publisher($user);
        $privatePilot = PartnerAccess::privatePilot($user);
        $siren = PartnerAccess::siren($user);
        $current = $available && $link && ! $link->disabled_at && $link->siren === $siren
            && $link->client_id === config('einvoicing.partner.client_id');
        $ready = PartnerAccess::verified($user, $link);
        $verificationOnly = $available && PartnerAccess::verificationOnly($user);
        $proof = $ready && ! $verificationOnly ? PilotExchangeCheck::last($link) : null;
        $sending = PartnerGrants::allows($user, $link, 'send');
        $receiving = PartnerGrants::allows($user, $link, 'receive');
        $journey = $siren ? PartnerOnboarding::current($user) : null;
        $canApply = ! $available && PartnerOnboarding::canApply($user);
        $step = match (true) {
            $plan['readonly'] => 'readonly',
            $link && ! $current => 'suspended',
            ! $siren => 'identity',
            ! $available => 'preview',
            ! $link => 'authorize',
            $ready && $verificationOnly => 'checked',
            $sending => 'send',
            $ready => 'prepare',
            in_array('failed', [$link->company_status, $link->identity_status], true) => 'failed',
            in_array('needs_review', [$link->company_status, $link->identity_status], true) => 'review',
            default => 'verify',
        };

        return response()->view('pro.einvoices.company', compact('link', 'user', 'siren', 'available', 'ready', 'publisher', 'privatePilot', 'verificationOnly',
            'current', 'sending', 'receiving', 'step', 'plan', 'proof', 'journey', 'canApply', 'commercial', 'monthlyVolume') + ['readonly' => $plan['readonly']])
            ->header('Cache-Control', 'private, no-store');
    }

    public function application(Request $request)
    {
        $request->validate(['choice' => 'required|in:apply,withdraw,lookup,self', 'platform' => 'required_if:choice,self|nullable|in:none,existing,unknown', 'goal' => 'nullable|in:send,receive,both', 'assistance' => 'sometimes|boolean']);

        return $this->attempt(function () use ($request) {
            if (in_array($request->input('choice'), ['lookup', 'self'], true)) {
                $select = $request->input('choice') === 'self';
                if ($select && ($request->input('platform') !== 'none' || $request->boolean('assistance'))) {
                    throw new DomainException('Conservez votre plateforme actuelle et demandez un accompagnement avant tout changement.');
                }

                return to_route(self::HOME)->with('success', \App\Services\EInvoicing\PilotAdmission::checkCompany(
                    $request->user(), $select, (string) $request->input('goal')
                ));
            }
            $withdraw = $request->input('choice') === 'withdraw';
            PartnerOnboarding::apply($request->user(), $withdraw, $request->input('goal'), $request->boolean('assistance') || $request->input('platform') === 'existing');

            return to_route(self::HOME)->with('success', $withdraw
                ? 'Votre demande a été retirée.'
                : 'Demande transmise à l’équipe Prokejem. Retrouvez son avancement ici.');
        });
    }

    public function consent(Request $request)
    {
        $data = $request->validate(['connection' => 'required|integer', 'choice' => 'required|in:request,stop', 'confirm' => 'accepted']);

        return $this->attempt(function () use ($request, $data) {
            $this->access->consent($request->user(), (int) $data['connection'], $data['choice'] === 'request');

            return to_route(self::HOME)->with('success', $data['choice'] === 'request'
                ? 'Demande enregistrée. L’administration doit encore autoriser les échanges.'
                : 'Retour en vérification seule. Les échanges sont fermés.');
        });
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

            return to_route(self::HOME)->with('success', match (true) {
                ! $link->verified() => 'Autorisation enregistrée. Consultez les vérifications en cours.',
                PartnerAccess::verificationOnly($request->user()) => 'Votre entreprise est reliée. Vérification seule, sans échange de facture.',
                default => 'Votre entreprise est reliée. Vous pouvez vérifier vos destinataires.',
            });
        });
    }

    public function check(Request $request)
    {
        return $this->attempt(function () use ($request) {
            $this->access->inspect($request->user());

            return to_route(self::HOME)->with('success', 'Vérifications actualisées depuis SUPER PDP.');
        });
    }

    public function checkExchanges(Request $request)
    {
        return $this->attempt(function () use ($request) {
            $proof = PilotExchangeCheck::run($request->user());
            if ($proof['failed']) {
                return to_route(self::HOME)->with('error', 'Un original ou un retour doit être vérifié. Consultez le journal sans renvoyer la facture.');
            }

            return to_route(self::HOME)->with('success', $proof['sent'] || $proof['received']
                ? 'Contrôle local terminé. Consultez les résultats dans « Mes échanges réels ».'
                : 'Aucun échange réel à contrôler pour le moment. Les essais et imports manuels sont exclus.');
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

    /** Only the local state. No document contents or calls to SUPER PDP. */
    public function status(Request $request, int $id)
    {
        $doc = Document::where('user_id', $request->user()->id)->where('scope', 'member')
            ->select(['id', 'state'])->withMax('events', 'id')->findOrFail($id);

        return response()->json([
            'state' => $doc->state, 'label' => Document::STATES[$doc->state] ?? 'État à vérifier',
            'event' => (int) $doc->events_max_id,
        ])->header('Cache-Control', 'private, no-store');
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
            $review = $request->session()->get('partner_review');
            if (! $review || ! hash_equals($review['nonce'], $data['nonce'])) {
                throw new DomainException('Demande déjà traitée ou expirée. Consultez le journal.');
            }
            $this->delivery->send($request->user(), $doc, $review);
            $request->session()->forget('partner_review');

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

    public function sync(Request $request, PartnerSync $sync)
    {
        $target = route('pro.einvoices.index', ['tab' => 'inbox']);

        return $this->attempt(function () use ($request, $sync, $target) {
            $automatic = $request->boolean('scheduled');
            if ($automatic) {
                $link = PartnerAccess::link($request->user());
                abort_unless($link && \App\Services\EInvoicing\RecurringExchange::polling($request->user(), $link)
                    && $link->auto_grant_id == $request->integer('grant'), 403);
            }
            $result = $sync->run($request->user(), $automatic);
            $message = "Nouvelles factures : {$result['received']} · Événements ajoutés : {$result['changed']}.";

            return redirect($target)->with('success', $message.($result['more'] ? ' Poursuivez la relève pour la suite.' : ' Relève terminée.'));
        }, $target);
    }

    public function automatic(Request $request)
    {
        $request->validate(['active' => 'required|boolean']);
        $active = $request->boolean('active');

        return $this->attempt(function () use ($request, $active) {
            $this->access->setAutomatic($request->user(), $active, $request->integer('grant'));

            return to_route('pro.einvoices.index', ['tab' => 'inbox'])->with('success', $active ? 'Relève automatique activée.' : 'Relève automatique arrêtée.');
        });
    }

    public function reply(Request $request, int $id, PartnerInbox $inbox)
    {
        $doc = $this->own($request, $id);
        $data = $request->validate(['decision' => 'required|in:approve,refuse', 'confirm' => 'accepted',
            'reason' => ['required_if:decision,refuse', 'nullable', 'string', Rule::in(array_keys(\App\Services\EInvoicing\Exchange::REASONS))]]);
        $target = route('pro.einvoices.show', $doc);

        return $this->attempt(function () use ($inbox, $request, $doc, $data, $target) {
            $inbox->reply($request->user(), $doc, $data['decision'], $data['reason'] ?? null);

            return redirect($target)->with('success', 'Réponse enregistrée par SUPER PDP. Aucun paiement effectué.');
        }, $target);
    }

    public function scheduleReport(Request $request, int $id)
    {
        $doc = $this->own($request, $id);
        $request->validate([
            'active' => 'required|boolean', 'grant' => 'required|integer|min:1',
            'confirm' => $request->boolean('active') ? 'accepted' : 'nullable',
            'review' => $request->boolean('active') ? 'required|string|size:64' : 'nullable',
        ]);
        $target = route('pro.einvoices.show', $doc);

        return $this->attempt(function () use ($request, $doc, $target) {
            $active = $request->boolean('active');
            \App\Services\EInvoicing\ReportSchedule::change($request->user(), $doc, $active, $request->integer('grant'), (string) $request->input('review'));

            return redirect($target)->with('success', $active ? 'Programmation activée pour ce dossier.' : 'Programmation arrêtée.');
        }, $target);
    }

    public function report(Request $request, int $id, PartnerReporting $reporting)
    {
        $doc = $this->own($request, $id);
        $data = $request->validate(['entry' => ['required', 'regex:/^(sale|submit|payment-(full|[0-9]{1,19}))$/D'],
            'confirm' => 'accepted', 'fingerprint' => 'required|string|size:64']);
        $target = route('pro.einvoices.show', $doc);

        return $this->attempt(function () use ($request, $reporting, $doc, $target, $data) {
            $reporting->send($request->user(), $doc, $data['entry'], $data['fingerprint']);

            return redirect($target)->with('success', 'Retour de SUPER PDP enregistré. Consultez le journal pour vérifier le statut fiscal.');
        }, $target);
    }

    public function checkReport(Request $request, int $id, PartnerReporting $reporting)
    {
        $doc = $this->own($request, $id);
        $data = $request->validate(['entry' => ['required', 'regex:/^(sale|payment-(full|[0-9]{1,19}))$/D']]);
        $target = route('pro.einvoices.show', $doc);

        return $this->attempt(function () use ($request, $reporting, $doc, $target, $data) {
            $reporting->check($request->user(), $doc, $data['entry']);

            return redirect($target)->with('success', 'Statut de la remise vérifié sans nouvel envoi.');
        }, $target);
    }

    public function refresh(Request $request, int $id, PartnerSync $sync)
    {
        $doc = $this->own($request, $id);
        $target = route('pro.einvoices.show', $doc);

        return $this->attempt(function () use ($request, $sync, $doc, $target) {
            $sync->dossier($request->user(), $doc);

            return redirect($target)->with('success', 'Journal actualisé depuis SUPER PDP.');
        }, $target);
    }

    private function attempt(callable $work, ?string $target = null)
    {
        try {
            $response = $work();
        } catch (\App\Services\EInvoicing\ApprovalRequired $pending) {
            $response = redirect($target ?? route(self::HOME))->with('success', $pending->getMessage());
        } catch (DomainException|ConnectionException|DecryptException $error) {
            $response = redirect($target ?? route(self::HOME))->with('error', $error instanceof DomainException
                ? $error->getMessage() : 'Contrôle impossible. Consultez l’état de la connexion et le journal avant de réessayer.');
        }

        return $response->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
