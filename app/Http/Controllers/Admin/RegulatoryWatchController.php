<?php

namespace App\Http\Controllers\Admin;

use App\Models\RegulatoryEvent;
use App\Models\RegulatorySource;
use App\Services\RegulatoryWatch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class RegulatoryWatchController
{
    // This is a citation, never a URL to be fetched by the application.
    private const REFERENCE = '~\Ahttps://(?:www\.)?legifrance\.gouv\.fr/(?:jorf/(?:id/JORFTEXT|article_jo/JORFARTI)\d{12}|eli/arrete/\d{4}/\d{1,2}/\d{1,2}/[A-Z0-9]+/jo/(?:texte|article_1)|loda/(?:article_lc/LEGIARTI|id/JORFTEXT)\d{12}(?:/\d{4}-\d\d-\d\d)?)/?(?:[?#][^\s]*)?\z~D';

    public function index(Request $request)
    {
        $tab = match ($request->query('vue')) {
            'historique' => 'historique',
            'examen' => 'examen',
            default => 'suivi',
        };
        $topics = config('regulations');
        $sources = RegulatorySource::all()->keyBy('topic');
        $pending = RegulatoryEvent::where('state', 'pending')->latest('id')->get();
        $periods = RegulatoryWatch::periods();
        $rates = collect($periods)->mapWithKeys(fn ($period) => [$period => RegulatoryEvent::effectiveRate($period)]);
        $history = null;
        $filter = $request->query('theme');
        $filter = is_string($filter) && isset($topics[$filter]) ? $filter : null;
        if ($tab === 'historique') {
            $history = RegulatoryEvent::where('state', '!=', 'pending')
                ->when($filter, fn ($q) => $q->where('topic', $filter))
                ->orderByDesc('updated_at')->orderByDesc('id')->paginate(15)->withQueryString();
        }

        return response()->view('admin.regulations', compact('tab', 'topics', 'sources', 'pending', 'periods', 'rates', 'history', 'filter'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function check(string $topic, RegulatoryWatch $watch)
    {
        abort_unless(isset(config('regulations')[$topic]), 404);
        RegulatorySource::firstOrCreate(['topic' => $topic]);
        $ok = $watch->check($topic);

        return to_route('admin.regulations.index')->with($ok ? 'success' : 'error', $ok
            ? 'Vérification terminée. Les éventuels changements sont dans « À examiner ».'
            : 'Vérification indisponible ou déjà en cours. Le dernier relevé réussi est conservé.');
    }

    // Backup path if the Journal officiel publishes before the Service Public table is updated.
    public function propose(Request $request)
    {
        $data = $request->validate([
            'period' => ['required', Rule::in(RegulatoryWatch::periods())],
            'rate' => ['required', 'string', 'regex:/^\d{1,2}(?:[.,]\d{1,2})?$/D'],
            'reference' => $this->referenceRules(),
        ], ['rate.regex' => 'Saisissez un pourcentage avec deux décimales au maximum.', 'reference.regex' => $this->referenceError()]);
        $rate = (int) round((float) str_replace(',', '.', $data['rate']) * 100);
        if ($rate < 1 || $rate > 3333) {
            throw ValidationException::withMessages(['rate' => 'Le taux doit être compris entre 0,01 et 33,33 %.']);
        }
        DB::transaction(function () use ($data, $rate) {
            RegulatorySource::lockForUpdate()->findOrFail('interest');
            $period = $data['period'];
            if (RegulatoryEvent::where('period', $period)->where('state', 'pending')->exists()) {
                throw ValidationException::withMessages(['period' => 'Examinez d’abord la proposition en attente pour ce semestre.']);
            }
            if (RegulatoryEvent::effectiveRate($period)?->rate === $rate) {
                throw ValidationException::withMessages(['rate' => 'Ce taux est déjà enregistré pour ce semestre.']);
            }
            RegulatoryEvent::create([
                'topic' => 'interest', 'period' => $period, 'rate' => $rate, 'state' => 'pending',
                'summary' => 'Taux saisi manuellement à partir du Journal officiel.',
                'reference' => $this->orderForPeriod($period, $data['reference']),
            ]);
        });

        return to_route('admin.regulations.index', ['vue' => 'examen'])->with('success', 'Proposition enregistrée. Elle attend votre validation.');
    }

    public function decide(Request $request, int $id)
    {
        $event = RegulatoryEvent::findOrFail($id);
        $approve = $request->input('decision') === 'approve';
        $rules = [
            'decision' => ['required', Rule::in(['approve', 'dismiss'])],
            'note' => [$approve ? 'nullable' : 'required', 'string', 'max:600'],
            'confirmed' => ['accepted_if:decision,approve'],
        ];
        if ($approve && $event->period && ! $event->reference) {
            $rules['reference'] = $this->referenceRules();
        }
        $data = $request->validate($rules, [
            'confirmed.accepted_if' => 'Confirmez la vérification de la source officielle.',
            'note.required' => 'Indiquez pourquoi vous écartez cette proposition.',
            'reference.regex' => $this->referenceError(),
        ]);
        DB::transaction(function () use ($request, $data, $event, $approve) {
            RegulatorySource::lockForUpdate()->findOrFail($event->topic);
            $current = RegulatoryEvent::lockForUpdate()->findOrFail($event->id);
            if ($current->state !== 'pending') {
                throw ValidationException::withMessages(['decision' => 'Cette proposition a déjà été traitée ou remplacée.']);
            }
            if ($approve && $current->period && ! in_array($current->period, RegulatoryWatch::periods(), true)) {
                throw ValidationException::withMessages(['decision' => 'Ce semestre est passé. Vous pouvez classer cette proposition sans l’appliquer.']);
            }
            $reference = $current->reference;
            if ($approve && $current->period) {
                $reference = $this->orderForPeriod($current->period, $reference ?? $data['reference']);
            }
            $current->update([
                'state' => $approve ? 'approved' : 'dismissed',
                'note' => $data['note'] ?? null, 'reviewer_id' => $request->user()->id,
                'reviewed_at' => now(), 'reference' => $reference,
            ]);
        });

        return to_route('admin.regulations.index', ['vue' => 'examen'])->with('success',
            $approve && $event->period ? 'Taux validé pour le semestre indiqué. Les factures déjà émises restent inchangées.'
                : 'Décision enregistrée dans l’historique. Aucune règle de calcul modifiée.');
    }

    private function orderForPeriod(string $period, string $url): string
    {
        $path = rtrim(parse_url($url, PHP_URL_PATH), '/');
        $reference = 'https://www.legifrance.gouv.fr'.$path;
        if (RegulatoryEvent::where('topic', 'interest')->where('period', '!=', $period)
            ->whereIn('state', ['approved', 'configured'])->where('reference', $reference)->exists()) {
            throw ValidationException::withMessages(['reference' => 'Cet arrêté est déjà associé à un autre semestre. Vérifiez le lien sur Légifrance.']);
        }

        return $reference;
    }

    private function referenceRules(): array
    {
        return ['required', 'string', 'max:512', 'regex:'.self::REFERENCE];
    }

    private function referenceError(): string
    {
        return 'Utilisez le lien direct de l’arrêté ou de son article sur Légifrance.';
    }
}
