<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CloudflareIncidentJournal;
use App\Support\IncidentSlot;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class TrafficIncidentController extends Controller
{
    public function index(Request $request)
    {
        // Keep old bookmarks and notification links usable without a second dashboard.
        $params = $request->only(['origine', 'etat']);
        if ($request->integer('page') > 1) {
            $params['incident_page'] = $request->integer('page');
        }

        return redirect()->to(route('admin.security-activity', $params).'#sources');
    }

    public function import(Request $request, CloudflareIncidentJournal $journal)
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $request->validate(['export' => ['required', 'file', 'max:4096']]);
        $data = json_decode($request->file('export')->get(), true, 32);
        $events = $data['data']['viewer']['zones'][0]['firewallEventsAdaptive'] ?? $data['events'] ?? $data;
        if (is_array($events) && isset($events['rayName'])) {
            $events = [$events];
        }
        if (! is_array($events) || ! array_is_list($events) || count($events) > 2000) {
            return back()->withErrors(['export' => 'Sélectionnez un export JSON Cloudflare de 2 000 événements maximum.']);
        }
        $result = $journal->import($events);
        if (! $result['accepted']) {
            return back()->withErrors(['export' => 'Aucun blocage ou contrôle reconnu pour prokejem.fr sur les sept derniers jours.']);
        }

        return redirect()->to(route('admin.security-activity', ['origine' => 'cloudflare']).'#sources')
            ->with('review_message', "Import Cloudflare terminé. Événements ajoutés hors doublons · ".$result['added']);
    }

    public function reviewCloudflare(Request $request, int $event)
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $request->validate(['portee' => ['sometimes', 'required', 'in:instant,groupe']]);
        $slot = IncidentSlot::selected($request);
        $end = now('UTC')->startOfMinute();
        $events = DB::table('security_cloudflare_events')
            ->where('occurred_at', '>=', $slot?->from ?? $end->copy()->subWeek())
            ->where('occurred_at', '<', $slot?->until ?? $end)
            ->when($slot, fn ($query) => $query->where('action', 'block'));
        $record = (clone $events)->find($event);
        abort_unless($record, 404);
        if ($request->input('portee') === 'instant') {
            $events->where('occurred_at', $record->occurred_at);
        }
        $events->where('service', $record->service)->where('action', $record->action)->where('area', $record->area)
            ->where('id', '<=', $event)->whereNull('reviewed_at')
            ->update(['reviewed_at' => now('UTC'), 'reviewed_by' => $request->user()->id]);

        return $this->reviewed($request);
    }

    public function review(Request $request, int $window)
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $slot = IncidentSlot::selected($request);
        $end = intdiv(now()->timestamp, 60);
        $windows = DB::table('security_incident_windows')
            ->whereBetween('minute', $slot?->minutes() ?? [$end - 10080, $end - 1])
            ->when($slot, fn ($query) => $query->where('blocked', '>', 0));
        $record = (clone $windows)->find($window);
        abort_unless($record, 404);
        // Only acknowledge rows visible at the time the form was rendered.
        $windows->where('source', $record->source)
            ->where('id', '<=', $window)->whereNull('reviewed_at')
            ->update(['reviewed_at' => now('UTC'), 'reviewed_by' => $request->user()->id]);

        return $this->reviewed($request);
    }

    private function reviewed(Request $request)
    {
        $params = array_filter([
            'origine' => in_array($request->query('origine'), ['cloudflare', 'prokejem'], true) ? $request->query('origine') : null,
            'etat' => in_array($request->query('etat'), ['ouverts', 'examines'], true) ? $request->query('etat') : null,
        ]) + $request->only(['debut', 'fin']);

        return redirect()->to(route('admin.security-activity', $params).'#sources')
            ->with('review_message', 'Relevés examinés. Toute nouvelle activité suspecte sera signalée séparément.');
    }
}
