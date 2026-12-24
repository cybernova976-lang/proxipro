<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\EInvoicing\PublisherOnboarding;
use App\Support\UserLoginHistory;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

final class PublisherActivationController extends Controller
{
    public function show()
    {
        return response()->view('auth.publisher')->header('Cache-Control', 'private, no-store');
    }

    public function activate(Request $request, PublisherOnboarding $onboarding)
    {
        abort_if($request->user(), 403, 'Utilisez une fenêtre privée pour activer le nouvel espace.');
        $validator = Validator::make($request->all(), [
            'email' => 'required|string|email:rfc|max:254',
            'code' => ['required', 'string', 'regex:/^[0-9]{8}$/D'],
            'password' => ['required', 'string', 'confirmed', Password::min(12)->letters()->numbers()->max(40)],
            'terms' => 'accepted', 'pro_terms' => 'accepted',
        ], [
            'email.*' => 'Saisissez l’adresse qui a reçu votre invitation.',
            'code.*' => 'Saisissez les 8 chiffres du code reçu par e-mail.',
            'password.confirmed' => 'Les deux mots de passe doivent être identiques.',
            'password.*' => 'Choisissez 12 à 40 caractères, dont des lettres et des chiffres.',
            'terms.*' => 'Lisez et acceptez les conditions d’utilisation pour continuer.',
            'pro_terms.*' => 'Vérifiez les informations de l’entreprise et les conditions professionnelles.',
        ]);
        if ($validator->fails()) {
            return to_route('auth.publisher.show')->withErrors($validator);
        }
        try {
            $user = $onboarding->activate($request->input('email'), $request->input('code'), $request->input('password'), $request->ip());
        } catch (DomainException|UniqueConstraintViolationException) {
            return to_route('auth.publisher.show')->withErrors(['code' => 'Activation bloquée. Faites vérifier l’adresse et le SIRET par le support.']);
        }
        if (! $user) {
            return to_route('auth.publisher.show')->withErrors(['code' => 'Invitation incorrecte, expirée ou déjà utilisée. Vérifiez le dernier e-mail reçu.']);
        }

        $request->session()->invalidate();
        Auth::login($user);
        $request->session()->regenerate();
        UserLoginHistory::record($user, 'password');

        return to_route('pro.einvoices.partner.index')->with('success', 'Espace privé activé. Vérifiez votre entreprise avant de continuer.');
    }
}
