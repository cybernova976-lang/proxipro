<?php

namespace App\Http\Controllers;

use App\Services\ToolUsage;
use App\Support\ToolTraffic;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class ToolUsageController extends Controller
{
    public function __invoke(Request $request): Response
    {
        if ($request->input('event') === 'disable') {
            \App\Services\GuestPresence::forget($request);
            if ($request->hasSession() && $request->user()) {
                \App\Support\MemberPageShare::stop($request);
                app(\App\Services\UserPresence::class)->hideSection($request->user()->id, $request->session()->getId());
            }
            ToolUsage::forget($request);

            return response()->noContent();
        }
        // Never accept financial or account results from a browser.
        if (array_diff(array_keys($request->all()), ['page', 'event', 'mode', 'origin', '_token'])) {
            return response()->noContent(422);
        }
        $input = $request->validate([
            'page' => ['required', 'string', Rule::in(array_keys(ToolUsage::pages()))],
            'event' => ['required', 'string', Rule::in(array_keys(ToolUsage::BROWSER))],
            'mode' => ['required', 'in:browser,pwa'],
            'origin' => ['sometimes', 'required', 'string', 'prohibited_unless:event,view', Rule::in(array_keys(ToolTraffic::sources()))],
        ]);
        ToolUsage::browser($request, $input['page'], $input['event'], $input['mode'], $input['origin'] ?? null);

        return response()->noContent();
    }
}
