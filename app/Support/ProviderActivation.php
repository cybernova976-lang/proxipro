<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\JsonResponse;

/** Règles communes à l'activation depuis le profil et au parcours OAuth. */
final class ProviderActivation
{
    public static function incompleteProfile(User $user): ?JsonResponse
    {
        $missing = $user->profileMissingFields();
        if ($missing === []) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Complétez les informations manquantes de votre profil pour proposer vos services.',
            'missing_profile_fields' => array_column($missing, 'label'),
            'redirect' => route('profile.edit', ['parcours' => 'prestataire']),
        ], 422);
    }

    public static function statusRules(string $country): array
    {
        return [
            'business_type' => 'nullable|string|in:particulier,entreprise,auto_entrepreneur',
            'company_name' => 'required_if:business_type,entreprise,auto_entrepreneur|nullable|string|max:255',
            'siret' => ['bail', 'nullable', 'string', 'max:64', function ($attribute, $value, $fail) use ($country) {
                if (! User::validBusinessRegistrationNumber($value, $country)) {
                    $fail('Vérifiez votre numéro d’immatriculation. En France, le SIRET comporte 14 chiffres.');
                }
            }],
        ];
    }

    /** La gestion des services ne doit pas modifier le statut d'un prestataire existant. */
    public static function declaredStatus(User $user, array $data): array
    {
        if ($user->isServiceProvider() || $user->isProfessionnel()) {
            return [];
        }

        $type = $data['business_type'] ?? 'particulier';
        if ($type === 'particulier') {
            return ['account_type' => 'particulier', 'user_type' => 'particulier'];
        }

        return [
            'account_type' => 'professionnel',
            'user_type' => 'professionnel',
            'business_type' => $type,
            'pro_status' => $type === 'entreprise' ? 'entreprise' : 'auto-entrepreneur',
            'company_name' => $data['company_name'],
            'siret' => filled($data['siret'] ?? null)
                ? strtoupper(preg_replace('/[^A-Z0-9]/i', '', $data['siret']))
                : $user->siret,
            'max_active_ads' => $type === 'entreprise' ? 20 : 10,
        ];
    }
}
