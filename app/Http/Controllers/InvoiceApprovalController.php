<?php

namespace App\Http\Controllers;

use App\Models\User;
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

    public function trust(Request $request, int $id)
    {
        $actor = $this->principal($request);
        $data = $request->validate([
            'grant' => 'required|integer|min:1', 'previous' => 'required|integer|min:0',
            'mode' => 'required|in:trusted,manual', 'siren' => 'required_if:mode,trusted|nullable|string|digits:9',
            'confirm' => 'accepted_if:mode,trusted',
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
