<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SearchVisibility;
use App\Support\ServicePageCatalog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VisibilityReportController extends Controller
{
    public function __invoke(Request $request): View
    {
        $days = $request->integer('period', 30);
        $days = in_array($days, [7, 30, 90], true) ? $days : 30;
        $end = today();
        $start = $end->copy()->subDays($days - 1);
        $previous = $start->copy()->subDays($days);
        $trades = collect(ServicePageCatalog::categories())->pluck('trades')->flatten(1)
            ->pluck('name')->unique()->values();

        return view('admin.visibility', [
            ...SearchVisibility::report($start, $end, $previous),
            'families' => SearchVisibility::FAMILIES,
            ...compact('days', 'start', 'end', 'previous', 'trades'),
        ]);
    }
}
