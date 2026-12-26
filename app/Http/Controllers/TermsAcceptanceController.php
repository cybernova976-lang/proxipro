<?php

namespace App\Http\Controllers;

use App\Models\TermsVersion;
use Illuminate\Http\Request;

/**
 * Page où un membre accepte les conditions : la fin d'une inscription avec Google,
 * ou une nouvelle version publiée par l'administrateur.
 */
class TermsAcceptanceController extends Controller
{
    /** Message et fenêtre d'accueil de l'inscription avec Google, montrés une fois les conditions acceptées. */
    public const AFTER_ACCEPTANCE_KEY = 'terms.after_acceptance';

    public function show(Request $request)
    {
        $user = $request->user();
        if ($user->needsInitialTermsAcceptance()) {
            return view('legal.accept-terms-initial', ['email' => $user->email]);
        }

        $version = TermsVersion::current();
        if (! $version || TermsVersion::isPaused() || $user->hasAcceptedTerms($version)) {
            return redirect()->intended(route('feed'));
        }

        return view('legal.accept-terms', [
            'version' => $version,
            'continueUrl' => $request->session()->get('url.intended', route('feed')),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $initial = $user->needsInitialTermsAcceptance();
        if (! $initial && ! TermsVersion::current()) {
            return redirect()->route('feed');
        }

        $request->validate(
            ['accept' => ['accepted'], 'newsletter' => ['sometimes', 'accepted'], 'offers' => ['sometimes', 'accepted']],
            ['accept.accepted' => 'Cochez la case pour accepter les conditions.']
        );

        if (! $initial) {
            $user->acceptTerms(TermsVersion::current(), $request->ip(), 'prompt');

            return redirect()->intended(route('feed'))
                ->with('info', 'Merci : vous avez accepté les conditions d’utilisation.');
        }

        $user->acceptCurrentTerms($request->ip(), 'google');
        $user->update([
            'newsletter_subscribed' => $request->boolean('newsletter'),
            'offers_subscribed' => $request->boolean('offers'),
        ]);
        $after = (array) $request->session()->pull(self::AFTER_ACCEPTANCE_KEY, []);
        if (! empty($after['welcome'])) {
            $request->session()->flash('show_provider_welcome', true);
        }

        return redirect()->intended(route('feed'))
            ->with('success', $after['success'] ?? 'Merci : vous avez accepté les conditions d’utilisation.');
    }
}
