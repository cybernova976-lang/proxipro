<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DocumentAccess;
use App\Services\EInvoicing\PartnerCommerce;
use App\Services\EInvoicing\PartnerMeter;
use App\Services\EInvoicing\PilotEvidence;
use App\Services\EInvoicing\PilotExercise;
use App\Services\EInvoicing\PilotTrial;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class InvoiceTrialController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $trial = PilotTrial::find($user);
        $state = $trial ? PilotTrial::state($trial, $user) : null;
        $readonly = DocumentAccess::for($user)['readonly'];

        return response()->view('pro.einvoices.trial', compact('trial', 'state', 'readonly'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function decide(Request $request)
    {
        $data = $request->validate([
            'revision' => 'required|uuid', 'action' => 'required|in:accept,decline,leave',
            'confirm' => $request->input('action') === 'decline' ? 'sometimes' : 'accepted',
        ]);
        try {
            PilotTrial::decide($request->user(), $request->user(), $data);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return to_route('pro.trial.index')->with('success', $data['action'] === 'accept'
            ? 'Bienvenue dans le pilote. Votre exercice est prêt.' : 'Votre participation est arrêtée.');
    }

    public function play(Request $request)
    {
        $data = $request->validate([
            'sequence' => 'required|integer|min:0', 'revision' => 'required|uuid', 'action' => 'required|string|max:16',
            'role' => 'required_if:action,switch|in:seller,buyer',
            'reason' => ['required_if:action,refuse', Rule::in(['Quantité incorrecte', 'Prix à corriger', 'Prestation à préciser'])],
            'service' => ['required_if:action,save', Rule::in(['Création d’une affiche', 'Atelier de formation', 'Retouche de photos'])],
            'quantity' => 'required_if:action,save|integer|between:1,99',
            'price' => ['required_if:action,save', 'string', 'regex:/^(?!0+(?:[,.]0+)?$)\d{1,5}(?:[,.]\d{1,2})?\z/'],
        ]);

        return response()->json(['sequence' => PilotExercise::advance($request->user(), $data)]);
    }

    public function feedback(Request $request)
    {
        $data = $request->validate([
            'revision' => 'required|uuid', 'rating' => 'required|integer|between:1,5', 'feedback' => 'nullable|string|max:800',
        ]);
        $trial = PilotTrial::find($request->user());
        abort_unless($trial && in_array(PilotTrial::state($trial, $request->user()), ['active', 'expired'], true), 403);
        $saved = DB::table('einvoice_trials')->where('id', $trial->id)->where('revision', $data['revision'])->update([
            'feedback_at' => now(), 'rating' => $data['rating'],
            'feedback' => filled($data['feedback'] ?? '') ? Crypt::encryptString($data['feedback']) : null,
        ]);
        abort_unless($saved, 409);

        return to_route('pro.trial.index')->with('success', 'Merci, votre avis a été enregistré.');
    }

    public function overview(Request $request)
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $search = $request->isMethod('post') ? trim($request->validate(['search' => 'nullable|string|max:125'])['search'] ?? '') : '';
        $candidates = collect();
        if ($search !== '') {
            $candidates = User::where('account_type', 'professionnel')->where('is_active', true)
                ->whereNotNull('email_verified_at')->where(function ($query) use ($search) {
                    $query->where('email', $search)->orWhere('company_name', $search)
                        ->orWhereRaw("replace(siret, ' ', '') = ?", [str_replace(' ', '', $search)]);
                    if (ctype_digit($search) && strlen($search) < 11) {
                        $query->orWhere('id', (int) $search);
                    }
                })->limit(10)->get()->reject(fn ($user) => $user->isAdmin() || PilotTrial::find($user));
        }
        $query = DB::table('einvoice_trials');
        $stats = [
            'Invitations' => (clone $query)->count(), 'Acceptées' => (clone $query)->whereNotNull('accepted_at')->count(),
            'Exercice démarré' => (clone $query)->whereNotNull('played_at')->count(),
            'Au moins un succès' => (clone $query)->where('completed', '>', 0)->count(),
            'Incident simulé' => (clone $query)->where('incidents', '>', 0)->count(),
            'Avis reçus' => (clone $query)->whereNotNull('feedback_at')->count(),
            'Arrêts explicites' => (clone $query)->whereNotNull('closed_at')->count(),
            'Inactifs depuis 72 h' => (clone $query)->whereNotNull('accepted_at')->whereNull('closed_at')
                ->where('completed', 0)->whereRaw('coalesce(played_at, accepted_at) < ?', [now()->subHours(72)])->count(),
        ];
        $ids = (clone $query)->whereNotNull('accepted_at')->pluck('user_id')->all();
        $proof = $ids ? PilotEvidence::counts($ids) : [];
        $rows = $query->orderByDesc('id')->paginate(15);
        $users = User::whereIn('id', $rows->pluck('user_id'))->get()->keyBy('id');
        $month = now('Europe/Paris')->format('Y-m');
        $pool = DB::table('einvoice_trial_budget')->first();
        $used = $pool->month === $month ? $pool->reserved_cents : 0;
        $budget = PartnerCommerce::rules()['budget'];
        $meter = PartnerMeter::month($month);
        $events = DB::table('einvoice_trial_events')->latest('id')->limit(15)->get();
        $modes = array_intersect_key(config('einvoicing.partner'), array_flip(['trial_network', 'send', 'receive', 'reply', 'report', 'auto_sync', 'self_service']));

        return response()->view('admin.invoice-trials', compact('candidates', 'search', 'stats', 'rows', 'users',
            'used', 'budget', 'meter', 'events', 'modes', 'proof'))->header('Cache-Control', 'private, no-store');
    }

    public function manage(Request $request, int $id)
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $data = $request->validate([
            'action' => 'required|in:invite,pause,resume,plan', 'confirm' => 'accepted',
            'siret' => 'required_if:action,invite|string|digits:14', 'revision' => 'required_unless:action,invite|uuid',
            'limit_cents' => 'required_if:action,plan|integer|min:0|max:10000',
            'permissions' => 'sometimes|array|max:5', 'permissions.*' => ['string', 'distinct', Rule::in(array_keys(PilotTrial::SCOPES))],
        ]);
        $user = User::findOrFail($id);
        try {
            if ($data['action'] === 'invite') {
                PilotTrial::invite($request->user(), $user, $data['siret']);
            } else {
                PilotTrial::decide($request->user(), $user, $data);
            }
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return to_route('admin.einvoices.trials')->with('success', 'Décision enregistrée. Aucun e-mail ni aucune facture envoyés.');
    }
}
