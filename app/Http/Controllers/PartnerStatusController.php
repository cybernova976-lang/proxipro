<?php

namespace App\Http\Controllers;

use App\Models\ElectronicDocument as Document;
use App\Models\PublisherWorkspace;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Services\EInvoicing\PartnerAccess;
use App\Services\EInvoicing\PartnerCommerce;
use App\Services\EInvoicing\PartnerDashboard;
use App\Services\EInvoicing\PartnerGrants;
use App\Services\EInvoicing\PartnerUsage;
use App\Services\EInvoicing\PilotAdmission;
use App\Services\EInvoicing\PilotCandidate;
use App\Services\EInvoicing\PilotEvidence;
use App\Services\EInvoicing\PilotHealth;
use App\Services\EInvoicing\PilotRollout;
use App\Services\EInvoicing\ProductionCheck;
use App\Services\Recovery\PrivateR2;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PartnerStatusController extends Controller
{
    public function admission(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $data = $request->validate([
            'confirm' => 'accepted', 'previous' => 'required|uuid', 'siret' => 'required|string|digits:14',
            'action' => 'required|in:select,decline,prepare,restrict', 'connection' => 'nullable|integer|min:1',
        ]);
        try {
            PilotAdmission::decide($request->user(), User::findOrFail($id), $data);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Décision enregistrée. Aucun échange réel n’a été ouvert.');
    }

    public function preparation(Request $request)
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $siret = '';
        $report = null;
        if ($request->isMethod('post')) {
            $siret = $request->validate(['siret' => ['required', 'string', 'max:24']])['siret'];
            $siret = preg_replace('/\s+/', '', $siret);
            try {
                $report = \App\Services\EInvoicing\OperationApproval::execute($request->user(), null, ['register', ['SIRET' => $siret]],
                    fn () => PilotCandidate::assess($siret));
            } catch (DomainException $e) {
                return to_route('admin.einvoices.approvals')->with('error', $e->getMessage());
            }
        }

        return response()->view('admin.pilot-preparation', compact('siret', 'report'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function __invoke(Request $request, ProductionCheck $check)
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $config = config('einvoicing.partner');
        $ids = PartnerAccess::pilotIds();
        $publisher = PublisherWorkspace::where('siret', PublisherWorkspace::registeredSiret())
            ->first();
        $selected = in_array('publisher', $config['pilot_ids'], true);
        $filters = $request->validate(['month' => 'nullable|date_format:Y-m', 'search' => 'nullable|string|max:80']);
        $overview = PartnerDashboard::overview($ids, $filters['month'] ?? now('Europe/Paris')->format('Y-m'), $filters['search'] ?? '');
        $pilots = $overview['pilots'];
        $decisions = $pilots->getCollection()->mapWithKeys(fn (User $pilot) => [$pilot->id => PartnerAccess::lastDecision($pilot)]);
        $callback = PartnerAccess::callback();
        $verifiedAt = $check->lastVerifiedAt();
        $checks = [
            'Adresse de retour HTTPS' => str_starts_with($callback, 'https://'),
            'Application de production distincte' => PartnerAccess::configured(),
            'Comptes pilotes sélectionnés' => count($ids) > 0,
        ];
        $switches = ['Réception des originaux' => 'receive', 'Relève automatique sur accord' => 'auto_sync', 'Réponses aux fournisseurs' => 'reply',
            'Dépôt de factures' => 'send', 'Envoi des données de déclaration' => 'report'];
        $modes = array_map(fn ($key) => ($config[$key] ?? false) === true, $switches);
        $health = PilotHealth::counts();
        $incidents = PilotHealth::connections()
            ->orderByDesc('updated_at')->paginate(15, ['id', 'user_id', 'disabled_at', 'failures', 'synced_at', 'retry_at']);
        $pending = Document::where('scope', 'member')->whereIn('state', ['uncertain', 'pending'])->count();
        $connected = Link::whereNotNull('company_id')->whereNull('disabled_at')->where('company_status', 'verified')->where('identity_status', 'verified')->count();

        $evidence = PilotEvidence::counts();
        $sandbox = PilotEvidence::sandbox();
        $archiveCheck = \Illuminate\Support\Facades\DB::table('professional_archive_checks')->latest('id')->first();
        $backup = PrivateR2::status();
        $progress = $publisher ? PilotRollout::publisher($publisher, $selected, (bool) $verifiedAt, $archiveCheck, $pending || array_sum($health)) : null;
        $volume = PilotRollout::volume();

        return response()->view('admin.einvoices', $overview + compact('ids', 'callback', 'verifiedAt', 'checks', 'modes', 'incidents', 'pending', 'connected', 'evidence', 'sandbox', 'decisions', 'health', 'archiveCheck', 'backup', 'progress', 'volume'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function commerce(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $data = $request->validate([
            'previous' => 'required|integer|min:0', 'confirm' => 'accepted',
            'budget' => 'required|numeric|decimal:0,2|min:0.01|max:1000000',
            'plans' => 'present|array', 'plans.*' => 'array:included,volume,threshold',
            'plans.*.threshold' => 'sometimes|required|integer|min:1|max:100000',
            'plans.*.included' => 'sometimes|boolean', 'plans.*.volume' => 'required|integer|min:0|max:100000',
        ]);
        try {
            PartnerCommerce::save($request->user(), $data);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect(route('admin.einvoices', ['rules' => 1]).'#cost-rules')
            ->with('success', 'Seuil et formules enregistrés. Aucun échange ouvert, aucun tarif modifié.');
    }

    public function usage(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $data = $request->validate([
            'statement' => 'required|file|max:8192', 'month' => 'required|date_format:Y-m',
            'confirm' => 'accepted', 'replace' => 'nullable|boolean',
        ]);
        try {
            $count = PartnerUsage::import($request->user(), $request->file('statement')->getPathname(), $data['month'], $request->boolean('replace'));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return to_route('admin.einvoices', ['month' => $data['month']])->with('success', "Relevé enregistré. Entreprises rapprochées du pilote · $count.");
    }

    public function grants(Request $request, int $id, PartnerGrants $grants): RedirectResponse
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        abort_unless(in_array((string) $id, PartnerAccess::pilotIds(), true), 404);
        $data = $request->validate([
            'action' => 'required|in:draft,activate,close', 'previous' => 'required|integer|min:0',
            'connection' => 'required|integer|min:1', 'siren' => ['required', 'string', 'regex:/^[0-9]{9}$/D'],
            'directions' => 'required_unless:action,close|array|min:1|max:2',
            'directions.*' => 'string|distinct|in:send,receive', 'confirm' => 'accepted',
            'dispatch' => 'sometimes|in:manual,direct', 'daily_limit' => 'sometimes|integer|between:1,10000',
            'allow_sync' => 'sometimes|boolean', 'allow_reports' => 'sometimes|boolean',
            'monthly_limit' => 'sometimes|integer|between:1,10000', 'consent_costs' => 'sometimes|accepted',
        ]);
        try {
            $grants->decide($request->user(), User::findOrFail($id), $data);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', match ($data['action']) {
            'draft' => 'Plan enregistré. Aucun échange ouvert.',
            'activate' => 'Autorisation enregistrée pour les sens confirmés. Aucune facture transférée par cette action.',
            'close' => 'Envoi et réception fermés. La relève automatique est arrêtée.',
        });
    }

    public function verifyProduction(Request $request, ProductionCheck $check): RedirectResponse
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        try {
            $check->run();
        } catch (DomainException $e) {
            return to_route('admin.einvoices')->with('error', $e->getMessage());
        }

        return to_route('admin.einvoices')->with('success', 'Connexion de production vérifiée pour l’éditeur. Aucune facture consultée ou envoyée.');
    }

    public function pilot(Request $request, int $id, PartnerAccess $access): RedirectResponse
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $data = $request->validate([
            'decision' => 'required|in:pause,resume', 'previous' => 'required|integer|min:0', 'confirm' => 'accepted',
        ]);
        abort_unless(in_array((string) $id, PartnerAccess::pilotIds(), true), 404);
        try {
            $access->changePilot($request->user(), User::findOrFail($id), $data['decision'], (int) $data['previous']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $data['decision'] === 'pause'
            ? 'Accès pilote suspendu. Les copies restent consultables.'
            : 'Suspension levée. Les échanges nécessitent un nouveau plan et une nouvelle confirmation.');
    }
}
