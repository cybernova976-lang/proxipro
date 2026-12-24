<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\EInvoicing\PublisherOnboarding;
use App\Services\EInvoicing\VerificationOnboarding;
use App\Support\UserLoginHistory;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

final class PublisherActivationController extends Controller
{
    public function show(?string $reservation = null)
    {
        return response()->view('auth.publisher', compact('reservation'))->header('Cache-Control', 'private, no-store');
    }

    public function activate(Request $request, PublisherOnboarding $onboarding, VerificationOnboarding $verification, ?string $reservation = null)
    {
        abort_if($request->user(), 403, 'Utilisez une fenêtre privée pour activer le nouvel espace.');
        $back = $reservation ? route('auth.pilot.show', $reservation) : route('auth.publisher.show');
        $validator = Validator::make($request->all(), [
            'email' => 'required|string|email:rfc|max:254',
            'code' => ['required', 'string', 'regex:/^[0-9]{8}$/D'],
            'password' => ['required', 'string', 'confirmed', Password::min(12)->letters()->numbers()->max(40)],
            'status' => $reservation ? 'required|string|in:ei,micro' : 'prohibited',
            'terms' => 'accepted', 'pro_terms' => 'accepted',
        ], [
            'status.*' => 'Précisez le régime de votre entreprise individuelle.',
            'email.*' => 'Saisissez l’adresse qui a reçu votre invitation.',
            'code.*' => 'Saisissez les 8 chiffres du code reçu par e-mail.',
            'password.confirmed' => 'Les deux mots de passe doivent être identiques.',
            'password.*' => 'Choisissez 12 à 40 caractères, dont des lettres et des chiffres.',
            'terms.*' => 'Lisez et acceptez les conditions d’utilisation pour continuer.',
            'pro_terms.*' => 'Vérifiez les informations de l’entreprise et les conditions professionnelles.',
        ]);
        if ($validator->fails()) {
            return redirect($back)->withErrors($validator);
        }
        try {
            $user = $reservation
                ? $verification->activate($reservation, $request->input('email'), $request->input('code'),
                    $request->input('password'), $request->ip(), $request->input('status'))
                : $onboarding->activate($request->input('email'), $request->input('code'), $request->input('password'), $request->ip());
        } catch (DomainException|UniqueConstraintViolationException) {
            return redirect($back)->withErrors(['code' => 'Activation bloquée. Faites vérifier l’adresse et le SIRET par le support.']);
        }
        if (! $user) {
            return redirect($back)->withErrors(['code' => 'Invitation incorrecte, expirée ou déjà utilisée. Vérifiez le dernier e-mail reçu.']);
        }

        $request->session()->invalidate();
        Auth::login($user);
        $request->session()->regenerate();
        UserLoginHistory::record($user, 'password');

        return to_route('pro.einvoices.partner.index')->with('success', 'Espace privé activé. Vérifiez votre entreprise avant de continuer.');
    }
}
