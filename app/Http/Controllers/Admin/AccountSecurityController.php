<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\BackgroundSignal;
use App\Models\User;
use App\Services\GuestPresence;
use App\Services\MemberSecurityReport;
use App\Services\MemberSignals;
use App\Services\SecurityAlertContacts;
use App\Services\SecurityIncidentReport;
use App\Services\SecurityPush;
use App\Services\SecurityPushSender;
use App\Services\UserPresence;
use App\Support\AccountSecurityActivity;
use App\Support\AdminAccess;
use App\Support\AutomatedTraffic;
use App\Support\BlockedRequestChart;
use App\Support\DailyVisitorChart;
use App\Support\IncidentSlot;
use App\Support\RobotActivityChart;
use App\Support\RobotDistribution;
use App\Support\RobotHistory;
use App\Support\RobotSurge;
use App\Support\SecurityAlerts;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class AccountSecurityController extends Controller
{
    private const NOT_FAILURES = ['success', 'cancelled', 'pending'];
    private const REVIEW_SQL = "origin_state = 'mismatch' OR action IN ('login', 'traffic_limit')";
    private const HISTORY_SIZE = 10;

    /** One recent signal per robot type, regardless of pages or hits in its journal buckets. */
    private function activeRobots(Carbon $now): array
    {
        return DB::table('account_security_events')
            ->where('occurred_at', '>', $now->copy()->subMinute())
            ->where('occurred_at', '<=', $now)
            ->whereNotNull('agent_key')
            ->whereNotIn('agent_key', RobotDistribution::EXCLUDED)
            ->groupBy('agent_key')->selectRaw('agent_key, MAX(occurred_at) AS latest')
            ->orderByDesc('latest')->orderBy('agent_key')->get()
            ->map(static fn ($row) => (AutomatedTraffic::LABELS[$row->agent_key] ?? 'Robot non identifié')
                .' à '.Carbon::parse($row->latest, 'UTC')->timezone('Indian/Mayotte')->format('H:i:s'))
            ->all();
    }

    public function notifications(Request $request)
    {
        $actor = $request->user();
        abort_unless(SecurityAlertContacts::eligible($actor), 403);
        $action = $request->input('action');
        $mode = $request->input('mode');
        $code = $request->input('code');
        // Never flash a verification code back into the session or accept recipient overrides.
        abort_unless(in_array($action, ['request', 'verify', 'cancel', 'save', 'test'], true)
            && ! $request->hasAny(['email', 'phone', 'recipient', 'user_id']), 422);
        if ($action === 'save' || $action === 'verify') {
            abort_unless(in_array($mode, array_keys(SecurityAlertContacts::MODES), true)
                && ($action !== 'verify' || $mode !== 'mail'), 422);
        }
        try {
            if ($action === 'verify' && (! is_string($code) || ! preg_match('/^[0-9]{6}$/D', $code))) {
                throw new \DomainException('Saisissez les six chiffres du code reçu par SMS.');
            }
            $message = SecurityAlertContacts::update($actor, $action, is_string($mode) ? $mode : null, is_string($code) ? $code : null);
            $ok = true;
        } catch (\DomainException $error) {
            $message = $error->getMessage();
            $ok = false;
        }

        return redirect()->to(route('admin.security-activity').'#security-notifications')
            ->with('security_delivery_result', compact('message', 'ok'));
    }

    public function observe(Request $request, User $member)
    {
        abort_unless($request->user()->isPrincipalAdmin() && ! $member->isAdmin(), 403);
        $request->validate(['observe' => 'required|boolean']);
        $enabled = $request->boolean('observe');
        MemberSignals::observe($member, $enabled, $request->user()->id);

        return redirect()->to(route('admin.security-activity', ['account' => $member->id]).'#member-guard')
            ->with('guard_message', $enabled ? 'Observation activée. Accès du membre inchangés.' : 'Observation arrêtée.');
    }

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

    public function __invoke(Request $request, SecurityIncidentReport $incidentReport)
    {
        $filters = $request->validate([
            'action' => ['nullable', Rule::in([...array_keys(AccountSecurityActivity::ACTIONS), 'recovery'])],
            'method' => ['nullable', Rule::in(array_keys(AccountSecurityActivity::METHODS))],
            'outcome' => ['nullable', Rule::in([...array_keys(AccountSecurityActivity::OUTCOMES), 'failures'])],
            'journal' => ['nullable', Rule::in(['technique'])],
            'robot' => ['nullable', Rule::in(array_keys(AutomatedTraffic::LABELS))],
            'history' => ['nullable', Rule::in(array_keys(AutomatedTraffic::LABELS))],
            'activity' => ['nullable', Rule::in(['robots', 'checks', 'review'])],
            'account' => ['nullable', 'integer', 'min:1'],
        ] + SecurityIncidentReport::FILTERS);
        $incidentSlot = IncidentSlot::selected($request);
        $now = now('UTC');
        $technical = ($filters['journal'] ?? null) === 'technique';
        $detail = $technical || $request->routeIs('admin.security-activity.journal');
        $visitors = ! $detail && empty($filters['account']) ? GuestPresence::snapshot() : null;
        $guestSessions = $visitors['count'] ?? null;
        $livePanel = $visitors && $request->expectsJson()
            && in_array($request->header('X-Security-Panel'), ['presence', 'visitors'], true);
        if ($livePanel) {
            $request->attributes->set(BackgroundSignal::ATTRIBUTE, true);
            $live = [
                'guestSessions' => $guestSessions,
                'pagesHtml' => view('admin.security.guest-pages', compact('visitors'))->render(),
                'checkedAt' => $visitors['time'],
            ];
            if ($request->header('X-Security-Panel') === 'visitors') {
                return response()->json($live)->header('Cache-Control', 'private, no-store');
            }
        }

        // Use the same principal for every reader, including delegated administrators.
        $principalId = $request->user()->isPrincipalAdmin() ? $request->user()->id
            : User::where('role', 'admin')->where('email', config('admin.principal_admin.email'))->value('id');
        $members = UserPresence::onlineMembers($principalId);
        $breakdown = $livePanel || (! $detail && ! $request->expectsJson() && empty($filters['account']))
            ? MemberSecurityReport::online($members) : null;
        // Use the partition's total so a lease expiring mid-refresh cannot skew the header.
        $onlineProfiles = $members
            ->paginate(12, ['users.id', 'users.name', 'users.email', 'users.avatar', 'users.deleted_at',
                'presence.page_key', 'presence.page_state', 'presence.online_since'], 'presence_page',
                total: $breakdown === null ? null : array_sum($breakdown))
            ->withQueryString()->fragment('presence-title');

        if ($livePanel) {
            $activeRobots = $this->activeRobots($now);
            return response()->json($live + [
                'online' => $onlineProfiles->total(),
                'memberBreakdown' => $breakdown,
                'onlineRobots' => count($activeRobots),
                'activeRobots' => $activeRobots,
                'profilesHtml' => view('admin.security.online-profiles', compact('onlineProfiles'))->render(),
            ])->header('Cache-Control', 'private, no-store');
        }
        $alerts = SecurityAlerts::recent($now, $request->integer('account') ?: null);
        $window = DB::table('account_security_events')->whereBetween('occurred_at', [$now->copy()->subHours(48), $now]);
        $account = null;
        if (! empty($filters['account'])) {
            $account = User::withTrashed()->findOrFail($filters['account'], ['id', 'name', 'email', 'role', 'deleted_at']);
            $window->where('user_id', $account->id);
        }
        $activity = $filters['activity'] ?? null;
        $showDistribution = ($technical && empty($filters['robot']) && in_array($activity, [null, 'robots'], true))
            || (! $detail && ! $account && $request->expectsJson() && $request->header('X-Security-Panel') === 'robots');
        $automated = (clone $window)->whereNotNull('agent_key');
        $distribution = null;
        if (! $request->expectsJson() || $showDistribution || (! $detail && ! $account)) {
            [$byAgent, $activityCounts, $distribution] = $this->robotStats(
                clone $automated, $showDistribution, $request->expectsJson() ? $request->header('X-Robot-Version') : null
            );
        }

        // The 24-hour series can change even when the 48-hour totals stay the same.
        $trend = $showDistribution
            ? RobotActivityChart::make(clone $automated, $now, $activityCounts['robots'])
            : null;
        $blockedTrend = $showDistribution && ! $account ? BlockedRequestChart::make($now) : null;
        $visitorChart = $showDistribution && ! $account ? DailyVisitorChart::make($now) : null;
        $robotHistory = $showDistribution && ! $account ? RobotHistory::make($now, $alerts[RobotSurge::KIND] ?? null) : null;

        $window->whereNull('agent_key');
        $logins = (clone $window)->where('action', 'login');
        $successful = (clone $logins)->where('outcome', 'success');
        // Exclude only the principal's successful sign-ins from the general report.
        // Keep the audit trail, failed attempts, alerts and explicit account history intact.
        if (! $account && $principalId) {
            $successful->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', '<>', $principalId));
        }
        if ($request->expectsJson()) {
            $request->attributes->set(BackgroundSignal::ATTRIBUTE, true);

            return response()->json([
                'online' => $onlineProfiles->total(), 'guestSessions' => $guestSessions,
                'summary' => ! $detail && ! $account ? [
                    'logins' => $successful->count(),
                    'attempts' => (clone $logins)->whereNotIn('outcome', self::NOT_FAILURES)->count(),
                    'robots' => $activityCounts['robots'],
                    'checks' => $activityCounts['checks'],
                ] : null,
                'alertsHtml' => view('admin.security.alerts', compact('alerts'))->render(),
                'alertCount' => count($alerts),
                'profilesHtml' => view('admin.security.online-profiles', compact('onlineProfiles'))->render(),
                'robotTrend' => $trend && $trend['version'] !== $request->header('X-Robot-Trend')
                    ? view('admin.security.hourly-trend', compact('trend'))->render() : null,
                'blockedTrend' => $blockedTrend && $blockedTrend['version'] !== $request->header('X-Blocked-Trend')
                    ? view('admin.security.hourly-trend', ['trend' => $blockedTrend, 'blocked' => true])->render() : null,
                'visitorChart' => $visitorChart && $visitorChart['version'] !== $request->header('X-Visitor-Chart')
                    ? view('admin.security.daily-visitors', compact('visitorChart'))->render() : null,
                'robotHistory' => $robotHistory && $robotHistory['version'] !== $request->header('X-Robot-History')
                    ? view('admin.security.robot-history', compact('robotHistory'))->render() : null,
                'robotUpdate' => $distribution ? [
                    'counts' => $activityCounts + ['all' => $byAgent->sum()],
                    'html' => view('admin.security.robot-distribution', [
                        'distribution' => $distribution,
                        'base' => ($account ? ['account' => $account->id] : []) + ['journal' => 'technique'],
                    ])->render(),
                ] : [],
                'checkedAt' => $now->copy()->timezone('Indian/Mayotte')->format('H:i:s'),
            ])->header('Cache-Control', 'private, no-store');
        }

        $technicalEvents = null;
        if ($technical) {
            $automated->when($filters['robot'] ?? null, fn ($query, $agent) => $query->where('agent_key', $agent))
                ->when($activity === 'robots', fn ($query) => $query->whereNotIn('agent_key', RobotDistribution::EXCLUDED))
                ->when($activity === 'checks', fn ($query) => $query->whereIn('agent_key', RobotDistribution::CHECKS))
                ->when($activity === 'review', fn ($query) => $query->whereRaw('('.self::REVIEW_SQL.')'));
            $technicalEvents = $this->technicalByService($automated, $filters['history'] ?? null);
        }

        $inline = $detail && ! $account && $request->header('X-Security-Panel') === '1';
        if (! $inline) {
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
                'attempts' => (clone $logins)->whereNotIn('outcome', self::NOT_FAILURES)->count(),
                'cancelled' => (clone $logins)->where('outcome', 'cancelled')->count(),
                'pending' => (clone $logins)->where('outcome', 'pending')->count(),
                'robots' => $activityCounts['robots'],
                'checks' => $activityCounts['checks'],
                'direct' => (int) $byAgent->get('direct', 0),
            ];
            $recoveries = $this->recoveriesByAccount(clone $window);
        }
        $loginBreakdown = ($filters['action'] ?? null) === 'login' && ($filters['outcome'] ?? null) === 'success';
        if ($loginBreakdown) {
            $window = clone $successful;
        }
        $window
            ->when($filters['action'] ?? null, fn ($query, $action) => $action === 'recovery'
                ? $query->whereIn('action', AccountSecurityActivity::RECOVERY_ACTIONS)
                : $query->where('action', $action))
            ->when($filters['method'] ?? null, fn ($query, $method) => $query->where('method', $method))
            ->when($filters['outcome'] ?? null, fn ($query, $outcome) => $outcome === 'failures'
                ? $query->where('action', 'login')->whereNotIn('outcome', self::NOT_FAILURES)
                : $query->where('outcome', $outcome))
            ->orderByDesc('occurred_at')->orderByDesc('account_security_events.id');
        [$events, $eventCount] = $technical ? [null, 0] : $this->journalByPerson($window);

        if ($inline) {
            return response()->view('admin.security.counter-results', compact(
                'technical', 'technicalEvents', 'byAgent', 'activity', 'activityCounts', 'distribution', 'trend', 'blockedTrend', 'visitorChart', 'robotHistory',
                'loginBreakdown', 'events', 'eventCount', 'account', 'filters', 'now'
            ))->header('Cache-Control', 'private, no-store')->header('X-Security-Panel', '1');
        }

        $activeRobots = ! $detail && ! $account ? $this->activeRobots($now) : [];
        $onlineRobots = count($activeRobots);
        $guard = $detail ? null : ($account ? MemberSecurityReport::member($account->id) : MemberSecurityReport::overview());
        $incidents = ! $detail && ! $account ? $incidentReport->build($request, $incidentSlot) : null;
        $delivery = ! $detail && ! $account && $request->user()->isPrincipalAdmin()
            ? SecurityAlertContacts::panel($request->user()) : null;
        if ($delivery) {
            $delivery['current'] = SecurityPush::currentDevice($request);
            $delivery['pushKey'] = SecurityPushSender::configured() ? config('webpush.vapid.public_key') : null;
            $delivery['devices'] = SecurityPush::devices($request->user()->id)
                ->orderByDesc('p.created_at')->get(['p.device_id', 'p.created_at', 'd.browser']);
        }

        return response()->view('admin.account-security', compact('onlineProfiles', 'guestSessions', 'visitors', 'onlineRobots', 'activeRobots', 'loginProfiles', 'loginHistory', 'recoveries', 'summary', 'events', 'eventCount', 'account', 'filters', 'now',
            'technical', 'technicalEvents', 'byAgent', 'activity', 'activityCounts', 'distribution', 'trend', 'blockedTrend', 'visitorChart', 'robotHistory', 'alerts', 'delivery', 'loginBreakdown', 'detail', 'incidents', 'guard', 'breakdown'))
            ->header('Cache-Control', 'private, no-store');
    }

    /** One aggregate query for the counters and both views, independent of the history page. */
    private function robotStats(Builder $events, bool $showDistribution, ?string $previousVersion): array
    {
        $totals = $events->select('agent_key')->selectRaw('SUM(hit_count) as hits')
            ->selectRaw("SUM(CASE WHEN origin_state = 'mismatch' THEN hit_count ELSE 0 END) AS disputed")
            ->selectRaw('SUM(CASE WHEN '.self::REVIEW_SQL.' THEN hit_count ELSE 0 END) AS flagged')
            ->groupBy('agent_key')->orderByDesc('hits')->orderBy('agent_key')->get();
        $byAgent = $totals->pluck('hits', 'agent_key');
        $counts = [
            'robots' => $byAgent->except(RobotDistribution::EXCLUDED)->sum(),
            'checks' => $byAgent->only(RobotDistribution::CHECKS)->sum(),
            'review' => $totals->sum('flagged'),
        ];
        $version = hash('xxh3', $totals->toJson());
        $distribution = $showDistribution && $version !== $previousVersion
            ? RobotDistribution::make($byAgent, $totals->pluck('disputed', 'agent_key')) + ['version' => $version]
            : null;

        return [$byAgent, $counts, $distribution];
    }

    /** Page services first. Limit the detail rows per service even during heavy traffic. */
    private function technicalByService(Builder $events, ?string $expanded): LengthAwarePaginator
    {
        $groups = (clone $events)->select('agent_key')
            ->selectRaw('MAX(occurred_at) AS latest_at, COUNT(*) AS entries, SUM(hit_count) AS hits')
            ->selectRaw('SUM(CASE WHEN '.self::REVIEW_SQL.' THEN hit_count ELSE 0 END) AS flagged')
            ->groupBy('agent_key')->orderByDesc('latest_at')->orderBy('agent_key')
            ->paginate(12, ['*'], 'technical_page')
            ->appends(request()->except(['history', 'history_page']))->fragment('journal-title');
        if ($groups->isEmpty()) {
            return $groups;
        }

        $events->select('agent_key', 'action', 'method', 'outcome', 'occurred_at', 'hit_count', 'origin_state', 'public_path')
            ->orderByDesc('occurred_at')->orderByDesc('id');
        $recent = (clone $events)->whereIn('agent_key', $groups->pluck('agent_key'))
            ->groupLimit(self::HISTORY_SIZE + 1, 'agent_key')->get()->groupBy('agent_key');
        foreach ($groups as $group) {
            $agent = $group->agent_key;
            $rows = $recent->get($agent, collect());
            $group->latest = $rows->first();
            $total = $group->entries - 1;
            $page = $agent === $expanded ? LengthAwarePaginator::resolveCurrentPage('history_page') : 1;
            $page = min($page, max(1, (int) ceil($total / self::HISTORY_SIZE)));
            // Only the service whose history was paged needs an additional query.
            $previous = $page === 1 ? $rows->skip(1)
                : (clone $events)->where('agent_key', $agent)->offset(1 + ($page - 1) * self::HISTORY_SIZE)
                    ->limit(self::HISTORY_SIZE)->get();
            $group->history = (new LengthAwarePaginator($previous, $total, self::HISTORY_SIZE, $page, [
                'path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => 'history_page',
            ]))->withQueryString()->appends(['history' => $agent])->fragment('history-'.$agent);
        }

        return $groups;
    }

    /** Paginate people, not individual events. Only load full rows for the current page. */
    private function journalByPerson(Builder $window): array
    {
        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 25;
        $offset = ($page - 1) * $perPage;
        $positions = $selected = $addresses = [];
        $count = 0;
        foreach ((clone $window)->select('id', 'user_id', 'attempted_email')->cursor() as $row) {
            $count++;
            // Randomised ciphertext cannot be grouped in SQL. Never attach an old
            // unidentified attempt to an account that now owns the address.
            $address = null;
            if ($row->user_id !== null) {
                $key = 'user:'.$row->user_id;
            } else {
                $address = $this->attemptedEmail($row->attempted_email);
                $key = $address ? 'email:'.hash('sha256', mb_strtolower(trim($address))) : 'event:'.$row->id;
            }
            $index = $positions[$key] ??= count($positions);
            if ($index >= $offset && $index < $offset + $perPage) {
                $selected[$row->id] = $index;
                $addresses[$row->id] = $row->user_id === null ? $address : $this->attemptedEmail($row->attempted_email);
            }
        }

        $groups = $window->whereIntegerInRaw('account_security_events.id', array_keys($selected))
            ->leftJoin('users', 'users.id', '=', 'account_security_events.user_id')
            ->get(['account_security_events.*', 'users.name', 'users.email', 'users.deleted_at'])
            ->each(function ($event) use ($addresses) {
                $event->attempted_email = $addresses[$event->id];
            })->groupBy(fn ($event) => $selected[$event->id])->values();
        $paginator = new LengthAwarePaginator($groups, count($positions), $perPage, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
        ]);

        return [$paginator->withQueryString()->fragment('journal-title'), $count];
    }

    private function attemptedEmail(?string $encrypted): ?string
    {
        try {
            return $encrypted === null ? null : Crypt::decryptString($encrypted);
        } catch (DecryptException $error) {
            report($error);

            return null;
        }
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
