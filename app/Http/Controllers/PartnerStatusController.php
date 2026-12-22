<?php

namespace App\Http\Controllers;

use App\Models\ElectronicDocument as Document;
use App\Models\SuperPdpConnection as Link;
use App\Services\EInvoicing\PilotEvidence;
use Illuminate\Http\Request;

final class PartnerStatusController extends Controller
{
    public function __invoke(Request $request)
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $config = config('einvoicing.partner');
        $callback = rtrim(config('app.url'), '/').route('pro.einvoices.partner.callback', [], false);
        $checks = [
            'Adresse de retour HTTPS' => str_starts_with($callback, 'https://'),
            'Application de production distincte' => filled($config['client_id']) && filled($config['secret']) && $config['client_id'] !== config('einvoicing.sandbox.client_id'),
            'Comptes pilotes sélectionnés' => count(array_filter($config['pilot_ids'], fn ($id) => ctype_digit($id) && (int) $id > 0)) > 0,
        ];
        $switches = ['Réception des originaux' => 'receive', 'Relève automatique sur accord' => 'auto_sync', 'Réponses aux fournisseurs' => 'reply',
            'Dépôt de factures' => 'send', 'Envoi des données de déclaration' => 'report'];
        $modes = array_map(fn ($key) => ($config[$key] ?? false) === true, $switches);
        $incidents = Link::where(fn ($q) => $q->where('failures', '>', 0)->orWhereNotNull('disabled_at')
            ->orWhere(fn ($q) => $q->where('auto_sync', true)->where(fn ($q) => $q->where('synced_at', '<', now()->subMinutes(30))->orWhereNull('synced_at'))))
            ->orderByDesc('updated_at')->paginate(15, ['id', 'user_id', 'disabled_at', 'failures', 'synced_at', 'retry_at']);
        $pending = Document::where('scope', 'member')->whereIn('state', ['uncertain', 'pending'])->count();
        $connected = Link::whereNotNull('company_id')->whereNull('disabled_at')->where('company_status', 'verified')->where('identity_status', 'verified')->count();

        $evidence = PilotEvidence::counts();

        return response()->view('admin.einvoices', compact('callback', 'checks', 'modes', 'incidents', 'pending', 'connected', 'evidence'))
            ->header('Cache-Control','private, no-store');
    }
}
