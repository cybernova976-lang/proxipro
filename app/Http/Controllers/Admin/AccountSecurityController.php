<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\BackgroundSignal;
use App\Models\User;
use App\Support\AccountSecurityActivity;
use App\Support\AdminAccess;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class AccountSecurityController extends Controller
{
    public function lookup(Request $request)
    {
        // Keep the address out of URLs and never reassign historical events to a new owner.
        $validated = $request->validate([
            'lookup_email' => ['required', 'string', 'max:254', 'email'],
        ], ['lookup_email.*' => 'Saisissez une adresse e-mail complète et valide.']);
        $matches = User::query()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($validated['lookup_email'])])
            ->limit(2)->get(['id', 'name', 'email']);

        $member = $matches->count() === 1 ? $matches->first() : null;
        $message = match ($matches->count()) {
            0 => 'Aucun compte actuel ne correspond à cette adresse e-mail.',
            1 => 'Compte actuellement associé à cette adresse',
            default => 'Plusieurs comptes utilisent cette adresse avec des majuscules différentes. Aucun compte n’a été sélectionné.',
        };
        $journal = route('admin.security-activity', $member ? ['account' => $member->id] : []).'#journal-title';
        if (! $request->expectsJson()) {
            return redirect()->to($journal)->with('security_lookup_message', $message);
        }

        return response()->json([
            'message' => $message,
            'account' => $member ? [
                'name' => $member->name,
                'email' => $member->email,
                'journal' => $journal,
                'profile' => AdminAccess::allows($request->user(), 'admin.users.show')
                    ? route('admin.users.show', $member->id) : null,
            ] : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function __invoke(Request $request)
    {
        $filters = $request->validate([
            'action' => ['nullable', Rule::in([...array_keys(AccountSecurityActivity::ACTIONS), 'recovery'])],
            'method' => ['nullable', Rule::in(array_keys(AccountSecurityActivity::METHODS))],
            'account' => ['nullable', 'integer', 'min:1'],
        ]);
        $now = now('UTC');
        $onlineProfiles = User::where('is_active', true)->whereIn('id', DB::table('user_presence_leases')
            ->select('user_id')->where('expires_at', '>', $now))
            ->orderBy('name')->orderBy('id')
            ->paginate(12, ['id', 'name', 'email', 'avatar', 'deleted_at'], 'presence_page')
            ->withQueryString()->fragment('presence-title');
        $guestSessions = config('session.driver') === 'database'
            ? DB::connection(config('session.connection'))->table(config('session.table'))->whereNull('user_id')
                ->where('last_activity', '>', $now->copy()->subMinutes(5)->timestamp)->count()
            : null;

        if ($request->expectsJson()) {
            $request->attributes->set(BackgroundSignal::ATTRIBUTE, true);

            return response()->json([
                'online' => $onlineProfiles->total(), 'guestSessions' => $guestSessions,
                'profilesHtml' => view('admin.security.online-profiles', compact('onlineProfiles'))->render(),
                'checkedAt' => $now->copy()->timezone('Indian/Mayotte')->format('H:i:s'),
            ])->header('Cache-Control', 'private, no-store');
        }

        $window = DB::table('account_security_events')->where('occurred_at', '>=', $now->copy()->subHours(48))
            ->where('occurred_at', '<=', $now);
        $account = null;
        if (! empty($filters['account'])) {
            $account = User::withTrashed()->findOrFail($filters['account'], ['id', 'name', 'email', 'deleted_at']);
            $window->where('user_id', $account->id);
        }

        $logins = (clone $window)->where('action', 'login');
        $successful = (clone $logins)->where('outcome', 'success');
        $latestByMember = (clone $successful)->whereNotNull('user_id')
            ->select('user_id')->selectRaw('MAX(occurred_at) AS latest_at')->groupBy('user_id');
        $loginProfiles = DB::query()->fromSub($latestByMember, 'recent')
            ->join('users', 'users.id', '=', 'recent.user_id')
            ->orderByDesc('recent.latest_at')->orderBy('users.id')
            ->paginate(8, ['users.id', 'users.name', 'users.email', 'users.avatar', 'users.deleted_at'], 'login_page')
            ->withQueryString()->fragment('logins-title');
        $loginHistory = (clone $successful)->whereIn('user_id', $loginProfiles->pluck('id'))
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->get(['user_id', 'occurred_at', 'method'])->groupBy('user_id');
        $summary = [
            'logins' => $successful->count(),
            'members' => $loginProfiles->total(),
            'attempts' => $logins->where('outcome', '!=', 'success')->count(),
        ];
        $recoveries = $this->recoveriesByAccount(clone $window);
        $events = $window->leftJoin('users', 'users.id', '=', 'account_security_events.user_id')
            ->select('account_security_events.*', 'users.name', 'users.email', 'users.deleted_at')
            ->when($filters['action'] ?? null, fn ($query, $action) => $action === 'recovery'
                ? $query->whereIn('action', AccountSecurityActivity::RECOVERY_ACTIONS)
                : $query->where('action', $action))
            ->when($filters['method'] ?? null, fn ($query, $method) => $query->where('method', $method))
            ->orderByDesc('occurred_at')->orderByDesc('account_security_events.id')
            ->paginate(25)->withQueryString()->fragment('journal-title');

        foreach ($events as $event) {
            if ($event->attempted_email !== null) {
                try {
                    $event->attempted_email = Crypt::decryptString($event->attempted_email);
                } catch (DecryptException $error) {
                    $event->attempted_email = null;
                    report($error);
                }
            }
        }

        return response()->view('admin.account-security', compact('onlineProfiles', 'guestSessions', 'loginProfiles', 'loginHistory', 'recoveries', 'summary', 'events', 'account', 'filters', 'now'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function recoveriesByAccount(Builder $window): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $totals = $window->whereIn('action', AccountSecurityActivity::RECOVERY_ACTIONS)
            ->groupBy('user_id')->select('user_id')
            ->selectRaw("MAX(occurred_at) AS latest_at,
                COUNT(CASE WHEN action = 'reset_request' THEN 1 END) AS requests,
                COUNT(CASE WHEN action = 'reset_request' AND method = 'email' THEN 1 END) AS email_requests,
                COUNT(CASE WHEN action = 'reset_request' AND method = 'sms' THEN 1 END) AS sms_requests,
                COUNT(CASE WHEN action = 'sms_check' THEN 1 END) AS code_checks,
                COUNT(CASE WHEN action = 'sms_check' AND outcome = 'success' THEN 1 END) AS valid_codes,
                COUNT(CASE WHEN action = 'reset' THEN 1 END) AS submissions,
                COUNT(CASE WHEN action = 'reset' AND outcome = 'success' THEN 1 END) AS completions");

        return DB::query()->fromSub($totals, 'recovery')->leftJoin('users', 'users.id', '=', 'recovery.user_id')
            ->select('recovery.*', 'users.id', 'users.name', 'users.email', 'users.avatar', 'users.deleted_at')
            ->orderByDesc('latest_at')->orderBy('recovery.user_id')
            ->paginate(8, ['*'], 'recovery_page')->withQueryString()->fragment('recovery-title');
    }
}
