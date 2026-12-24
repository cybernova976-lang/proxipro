<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EInvoicing\InvoiceAlerts;
use App\Services\EInvoicing\InvoiceContacts;
use App\Services\EInvoicing\InvoiceTrust;
use App\Services\EInvoicing\OperationApproval;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class InvoiceApprovalController extends Controller
{
    private function principal(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor->is_active && $actor->isPrincipalAdmin(), 403);

        return $actor;
    }

    public function index(Request $request)
    {
        $this->principal($request);
        $pending = OperationApproval::pending();
        $history = $request->boolean('history');
        $rows = DB::table('einvoice_approvals')
            ->when($request->integer('ticket'), fn ($q, $ticket) => $q->where('id', $ticket))
            ->when(! $history, fn ($q) => $q->whereIn('state', ['pending', 'approved'])->where('expires_at', '>', now())
                ->orderByRaw("CASE WHEN state = 'pending' THEN 0 ELSE 1 END")->orderBy('expires_at'))
            ->latest('id')->paginate(12)->withQueryString()->through([OperationApproval::class, 'describe']);
        $events = DB::table('einvoice_trust_events')->latest('id')->limit(8)->get();

        return response()->view('admin.invoice-approvals', compact('rows', 'history', 'pending', 'events'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function decide(Request $request, int $id)
    {
        $actor = $this->principal($request);
        $data = $request->validate([
            'decision' => 'required|in:approved,denied,withdrawn', 'fingerprint' => 'required|string|size:64',
            'siren' => 'required_if:decision,approved|nullable|string|digits:9', 'confirm' => 'accepted_if:decision,approved',
        ]);
        try {
            OperationApproval::decide($actor, $id, $data);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return to_route('admin.einvoices.approvals')->with('success', match ($data['decision']) {
            'approved' => 'Accord individuel valable une heure. La même action doit être relancée par son demandeur.',
            'denied' => 'Demande refusée. Aucune transmission.',
            'withdrawn' => 'Accord retiré avant utilisation.',
        });
    }

    public function alerts(Request $request)
    {
        $actor = $this->principal($request);
        $settings = InvoiceContacts::settings();
        $groups = InvoiceAlerts::GROUPS;
        $activity = DB::table('einvoice_alerts')->where(fn ($q) => $q->where('user_id', $actor->id)->orWhere('admin', false))
            ->whereIn('status', ['sent', 'uncertain', 'failed', 'fallback'])
            ->latest('updated_at')->latest('id')->limit(20)->get();
        $issues = DB::table('einvoice_alerts')->where('updated_at', '>=', now()->subDay())
            ->whereIn('status', ['failed', 'uncertain'])->count();

        return response()->view('admin.invoice-alerts', compact('settings', 'groups', 'activity', 'issues'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function settings(Request $request)
    {
        $actor = $this->principal($request);
        $data = $request->validate([
            'channels' => 'required|array:'.implode(',', array_keys(InvoiceAlerts::GROUPS)),
            'channels.*' => 'array|max:3', 'channels.*.*' => 'in:bell,mail,push',
            'sms_limit' => 'required|integer|between:0,10000',
        ]);
        $channels = $data['channels'] + array_fill_keys(array_keys(InvoiceAlerts::GROUPS), []);
        foreach ($channels as $kind => $group) {
            if ($kind !== 'direct' && ! array_intersect(['bell', 'mail'], $group)) {
                return back()->withInput()->withErrors(['channels' => 'Gardez au moins la cloche ou l’e-mail sur chaque ligne, sauf les dépôts directs réussis.']);
            }
        }

        return DB::transaction(function () use ($data, $request, $actor, $channels) {
            $current = DB::table('einvoice_alert_settings')->lockForUpdate()->find(1);
            if ($data['sms_limit'] > $current->sms_limit && ! $request->boolean('authorize_sms')) {
                return back()->withInput()->withErrors(['sms_limit' => 'Confirmez les frais avant d’augmenter le plafond SMS.']);
            }
            DB::table('einvoice_alert_settings')->where('id', 1)->update([
                'channels' => json_encode($channels, JSON_THROW_ON_ERROR), 'sms_limit' => $data['sms_limit'],
                'actor_id' => $actor->id, 'updated_at' => now(),
            ]);

            return back()->with('success', 'Vos alertes de facturation ont été mises à jour.');
        });
    }

    public function trust(Request $request, int $id)
    {
        $actor = $this->principal($request);
        $data = $request->validate([
            'grant' => 'required|integer|min:1', 'previous' => 'required|integer|min:0',
            'mode' => 'required|in:trusted,manual', 'siren' => 'required_if:mode,trusted|nullable|string|digits:9',
            'confirm' => 'accepted_if:mode,trusted', 'daily_limit' => 'exclude_unless:mode,trusted|sometimes|integer|between:1,10000',
        ]);
        try {
            InvoiceTrust::change($actor, User::findOrFail($id), $data);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $data['mode'] === 'trusted'
            ? 'Envois sans validation unitaire autorisés pour cette entreprise. Aucune demande en attente n’a été exécutée.'
            : 'Validation avant chaque envoi rétablie pour cette entreprise.');
    }
}
