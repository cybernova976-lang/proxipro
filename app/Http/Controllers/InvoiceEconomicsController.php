<?php

namespace App\Http\Controllers;

use App\Models\ElectronicDocument;
use App\Services\EInvoicing\InvoiceEconomics;
use App\Support\PlatformFeatures;
use App\Support\ProviderSubscriptionPlans;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

class InvoiceEconomicsController extends Controller
{
    public function __invoke(Request $request, InvoiceEconomics $calculator): Response
    {
        abort_unless($request->user()->isPrincipalAdmin(), 403);
        $rules = ['pricing' => ['required', 'in:flat,tiers']];
        foreach (InvoiceEconomics::INPUTS as $field => [, , $min, $max, $step]) {
            $rules[$field] = ['required', $step === 1 ? 'integer' : 'numeric', "between:$min,$max"];
        }
        $form = $request->query() + InvoiceEconomics::defaults();
        $validator = Validator::make($form, $rules);
        $invalid = $validator->fails();
        $input = $invalid ? InvoiceEconomics::defaults() : $validator->validated();
        $plans = $calculator->project($input, ProviderSubscriptionPlans::catalog());
        $monthlyGb = $input['accounts'] * $input['volume'] * $input['size'] / 1000;
        $budgetGb = $monthlyGb * InvoiceEconomics::BUDGET_MONTHS * InvoiceEconomics::BUDGET_COPIES;
        $open = PlatformFeatures::proSubscriptionsEnabled();
        $now = now('Europe/Paris');
        $observed = ElectronicDocument::where('scope', 'member')->whereNotNull('remote_id')
            ->where('created_at', '>=', $now->copy()->startOfMonth()->utc())
            ->where('created_at', '<=', $now->copy()->utc())
            ->selectRaw('direction, COUNT(*) AS quantity')->groupBy('direction')->pluck('quantity', 'direction');

        return response()->view('admin.einvoice-economics', compact('input', 'invalid', 'plans', 'open', 'observed', 'now', 'monthlyGb', 'budgetGb'), $invalid ? 422 : 200)
            ->header('Cache-Control', 'private, no-store');
    }
}
