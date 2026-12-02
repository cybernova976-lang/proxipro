<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CampaignTracker;
use Illuminate\Http\Request;

/**
 * Ce que rapportent les campagnes de publicité : visites, inscriptions et
 * demandes publiées, par campagne. Uniquement des nombres mesurés.
 */
class CampaignReportController extends Controller
{
    public function __invoke(Request $request, CampaignTracker $campaigns)
    {
        $period = in_array((int) $request->query('period'), [7, 30, 90], true) ? (int) $request->query('period') : 30;
        $end = today();
        $start = $end->copy()->subDays($period - 1);
        $rows = $campaigns->report($start, $end);

        return view('admin.campaigns', [
            'period' => $period,
            'start' => $start,
            'end' => $end,
            'rows' => $rows,
            'totals' => [
                'visits' => $rows->sum('visits'),
                'signup_clients' => $rows->sum('signup_clients'),
                'signup_providers' => $rows->sum('signup_providers'),
                'demands' => $rows->sum('demands'),
            ],
            // Adresses prêtes à coller dans Google Ads. « {keyword} » est remplacé par Google au clic.
            'links' => [
                ['id' => 'pkCampaignClient', 'label' => 'Annonce pour les particuliers', 'url' => $campaigns->taggedUrl(route('landing.alternative'), 'google', 'cpc', 'alternative-particuliers', '{keyword}')],
                ['id' => 'pkCampaignProvider', 'label' => 'Annonce pour les prestataires', 'url' => $campaigns->taggedUrl(route('landing.alternative.providers'), 'google', 'cpc', 'alternative-prestataires', '{keyword}')],
            ],
        ]);
    }
}
