<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\BackgroundSignal;
use App\Models\User;
use App\Support\AccountSecurityActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class AccountSecurityController extends Controller
{
    public function __invoke(Request $request)
    {
        $filters = $request->validate([
            'action' => ['nullable', Rule::in(array_keys(AccountSecurityActivity::ACTIONS))],
            'method' => ['nullable', Rule::in(array_keys(AccountSecurityActivity::METHODS))],
            'account' => ['nullable', 'integer', 'min:1'],
        ]);
        $now = now('UTC');
        $online = User::where('is_active', true)->whereIn('id', DB::table('user_presence_leases')
            ->select('user_id')->where('expires_at', '>', $now))->count();
        $guestSessions = config('session.driver') === 'database'
            ? DB::connection(config('session.connection'))->table(config('session.table'))->whereNull('user_id')
                ->where('last_activity', '>', $now->copy()->subMinutes(5)->timestamp)->count()
            : null;

        if ($request->expectsJson()) {
            $request->attributes->set(BackgroundSignal::ATTRIBUTE, true);

            return response()->json([
                'online' => $online, 'guestSessions' => $guestSessions,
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
        $summary = [
            'logins' => (clone $successful)->count(),
            'members' => $successful->distinct()->count('user_id'),
            'attempts' => $logins->where('outcome', '!=', 'success')->count(),
            'requests' => (clone $window)->where('action', 'reset_request')->count(),
            'resets' => (clone $window)->where('action', 'reset')->where('outcome', 'success')->count(),
        ];
        $events = $window->leftJoin('users', 'users.id', '=', 'account_security_events.user_id')
            ->select('account_security_events.*', 'users.name', 'users.email', 'users.deleted_at')
            ->when($filters['action'] ?? null, fn ($query, $action) => $query->where('action', $action))
            ->when($filters['method'] ?? null, fn ($query, $method) => $query->where('method', $method))
            ->orderByDesc('occurred_at')->orderByDesc('account_security_events.id')
            ->paginate(25)->withQueryString();

        return response()->view('admin.account-security', compact('online', 'guestSessions', 'summary', 'events', 'account', 'filters', 'now'))
            ->header('Cache-Control', 'private, no-store');
    }
}
