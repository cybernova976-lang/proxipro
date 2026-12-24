<?php

namespace App\Http\Controllers;

use App\Models\ElectronicDocument as Document;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Services\EInvoicing\PartnerAccess;
use App\Services\EInvoicing\PilotEvidence;
use App\Services\EInvoicing\PilotHealth;
use App\Services\EInvoicing\ProductionCheck;
use App\Services\Recovery\PrivateR2;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PartnerStatusController extends Controller
{
    public function __invoke(Request $request, ProductionCheck $check)
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $config = config('einvoicing.partner');
        $ids = array_unique(array_filter($config['pilot_ids'], fn ($id) => ctype_digit($id) && (string) (int) $id === $id && (int) $id > 0));
        $pilots = User::whereIn('id', $ids)->orderBy('id')->paginate(10, ['id', 'company_name'], 'pilots');
        $decisions = $pilots->getCollection()->mapWithKeys(fn (User $pilot) => [$pilot->id => PartnerAccess::lastDecision($pilot)]);
        $callback = PartnerAccess::callback();
        $verifiedAt = $check->lastVerifiedAt();
        $checks = [
            'Adresse de retour HTTPS' => str_starts_with($callback, 'https://'),
            'Application de production distincte' => PartnerAccess::configured(),
            'Comptes pilotes sélectionnés' => $pilots->total() > 0,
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

        return response()->view('admin.einvoices', compact('callback', 'verifiedAt', 'checks', 'modes', 'incidents', 'pending', 'connected', 'evidence', 'sandbox', 'pilots', 'decisions', 'health', 'archiveCheck', 'backup'))
            ->header('Cache-Control', 'private, no-store');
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
        abort_unless(in_array((string) $id, config('einvoicing.partner.pilot_ids'), true), 404);
        try {
            $access->changePilot($request->user(), User::findOrFail($id), $data['decision'], (int) $data['previous']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $data['decision'] === 'pause'
            ? 'Accès pilote suspendu. Les copies restent consultables.'
            : 'Suspension levée. L’entreprise doit réactiver elle-même la relève automatique.');
    }
}
