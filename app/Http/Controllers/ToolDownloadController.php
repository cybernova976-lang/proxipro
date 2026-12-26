<?php

namespace App\Http\Controllers;

use App\Models\ToolDocument;
use App\Services\ToolDownloadAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ToolDownloadController extends Controller
{
    /** Refresh the session after sign-in in another tab without unloading the local work. */
    public function session(Request $request): JsonResponse
    {
        ToolDocument::browser($request);
        $user = $request->user();
        $provider = $user && ($user->isProfessionnel() || $user->isServiceProvider());

        return response()->json([
            'token' => csrf_token(),
            'member' => (bool) $user,
            'premium' => $user?->hasActiveProSubscription() ?? false,
            'feed' => $user ? route('feed', ['mode' => $provider ? 'provider' : 'client'], false) : null,
            'label' => $provider ? 'Fil prestataire' : 'Fil particulier',
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->isJson() && ! array_diff(array_keys($request->all()), ['tool', 'fingerprint', 'pages']), 422);
        $data = $request->validate([
            'tool' => ['required', 'string', 'max:40'],
            'fingerprint' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'pages' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);
        abort_unless(ToolDownloadAccess::applies($data['tool']), 422);
        $result = ToolDownloadAccess::grant($request, $data['tool'], $data['fingerprint'], (int) $data['pages']);

        return response()->json(['status' => $result], in_array($result, ['login', 'subscribe'], true) ? 403 : 200)
            ->header('Cache-Control', 'no-store, private');
    }
}
