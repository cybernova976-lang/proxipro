<?php

namespace App\Http\Controllers;

use App\Support\BellNotifications;
use App\Support\AccountSecurityActivity;
use App\Models\Conversation;
use App\Models\ManagedEmail;
use App\Models\User;
use App\Services\ProviderSubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SettingsController extends Controller
{
    /**
     * Afficher la page des paramètres
     */
    public function index()
    {
        $user = Auth::user();

        return view('settings.index', compact('user'));
    }

    /**
     * Mettre à jour le mot de passe
     */
    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = Auth::user();

        if (! Hash::check($request->current_password, $user->password)) {
            AccountSecurityActivity::record('change', 'password', 'invalid', $user->id);
            return back()->withErrors(['current_password' => 'Le mot de passe actuel est incorrect.']);
        }

        if (\App\Services\PrincipalFactor::appliesTo($user)) {
            \Illuminate\Support\Facades\DB::transaction(function () use ($request, $user) {
                \App\Services\PrincipalFactor::state($user, true);
                abort_unless(\App\Services\PrincipalDevices::valid($request, $user), 403);
                $user->update(['password' => Hash::make($request->password)]);
                \App\Services\PrincipalNotices::record($user, 'password');
                \App\Services\PrincipalDevices::revokeAll($user);
            });
            AccountSecurityActivity::record('change', 'password', 'success', $user->id);
            Auth::logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('success', 'Mot de passe modifié. Reconnectez-vous sur vos appareils.');
        }

        $user->update(['password' => Hash::make($request->password)]);
        AccountSecurityActivity::record('change', 'password', 'success', $user->id);

        return back()->with('success', 'Mot de passe mis à jour avec succès !');
    }

    /**
     * Mettre à jour les préférences de notification
     */
    public function updateNotifications(Request $request)
    {
        $request->validate([
            'email_notifications' => ['sometimes', 'boolean'],
            'newsletter_subscribed' => ['sometimes', 'boolean'],
            'offers_subscribed' => ['sometimes', 'boolean'],
            'draft_reminders_enabled' => ['sometimes', 'boolean'],
            'pro_notifications_email' => ['sometimes', 'boolean'],
        ]);
        $user = Auth::user();

        $user->update([
            'email_notifications' => $request->boolean('email_notifications'),
            'newsletter_subscribed' => $request->boolean('newsletter_subscribed'),
            'offers_subscribed' => $request->boolean('offers_subscribed'),
            'draft_reminders_enabled' => $request->boolean('draft_reminders_enabled'),
            'pro_notifications_email' => $request->boolean('pro_notifications_email'),
        ]);

        ManagedEmail::where('user_id', $user->id)
            ->whereIn('status', [ManagedEmail::STATUS_PENDING, ManagedEmail::STATUS_FAILED])
            ->whereIn('type', array_filter([
                ! $user->email_notifications || ! $user->newsletter_subscribed ? 'newsletter' : null,
                ! $user->email_notifications || ! $user->offers_subscribed ? 'offers' : null,
                ! $user->email_notifications || ! $user->draft_reminders_enabled ? 'abandoned_demand' : null,
            ]))->update(['status' => ManagedEmail::STATUS_CANCELLED]);

        return redirect()->to(route('settings.index').'#notifications')
            ->with('success', 'Préférences enregistrées. Les communications désactivées en attente ont été annulées.');
    }

    /**
     * Interrupteurs de la cloche : chaque catégorie proposée et non cochée est coupée.
     * Une catégorie qui n'est pas proposée à ce membre garde son réglage.
     */
    public function updateBell(Request $request)
    {
        $user = Auth::user();
        $offered = array_keys(BellNotifications::categoriesFor($user));
        $request->validate(['bell' => ['sometimes', 'array'], 'bell.*' => ['in:1']]);
        $kept = array_keys((array) $request->input('bell', []));

        $muted = array_values(array_unique(array_merge(
            array_diff((array) ($user->muted_bell_categories ?? []), $offered),
            array_diff($offered, $kept),
        )));
        $user->forceFill(['muted_bell_categories' => $muted === [] ? null : $muted])->save();

        return redirect()->to(route('settings.index').'#cloche')
            ->with('success', 'Préférences de la cloche enregistrées.');
    }

    /**
     * Mettre à jour les paramètres de confidentialité
     */
    public function updatePrivacy(Request $request)
    {
        $user = Auth::user();

        $user->update([
            'profile_public' => $request->boolean('profile_public'),
            'show_email' => $request->boolean('show_email'),
            'show_phone' => $request->boolean('show_phone'),
        ]);

        return back()->with('success', 'Paramètres de confidentialité mis à jour !');
    }

    public function updateAdminVisibility(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isAdmin(), 403);
        $request->validate(['visible' => ['required', 'boolean']]);
        $visible = $request->boolean('visible');

        DB::transaction(function () use ($user, $visible) {
            $user->forceFill(['admin_profile_visible' => $visible])->save();
            if (! $visible) {
                DB::table('user_presence_leases')->where('user_id', $user->id)->delete();
            }
        });
        foreach ([
            'homepage.public_category_counts', 'feed:activity:v1',
            'feed:active-category-counts:v2:all', 'feed:active-category-counts:v2:offre',
            'feed:active-category-counts:v2:demande',
        ] as $key) {
            Cache::forget($key);
        }

        return back()->with('success', $visible ? 'Mode invisible désactivé.' : 'Mode invisible activé.');
    }

    /**
     * Supprimer le compte et toutes les données personnelles
     */
    public function deleteAccount(Request $request, ProviderSubscriptionService $subscriptions)
    {
        $rules = [
            'confirm_delete' => 'required|accepted',
            'reason' => 'nullable|string|max:500',
        ];

        $user = Auth::user();

        // Les utilisateurs OAuth n'ont pas de mot de passe
        if (! $user->isOAuthUser()) {
            $rules['password'] = 'required';
        }

        $request->validate($rules, [
            'password.required' => 'Veuillez saisir votre mot de passe.',
            'confirm_delete.required' => 'Vous devez confirmer la suppression.',
            'confirm_delete.accepted' => 'Vous devez confirmer la suppression.',
        ]);

        // Vérifier le mot de passe (sauf OAuth)
        if (! $user->isOAuthUser() && ! Hash::check($request->password, $user->password)) {
            return back()->withErrors(['password' => 'Mot de passe incorrect.']);
        }

        // Une commande en cours engage une autre personne et parfois de l'argent
        // bloqué : le compte ne se supprime pas tant qu'elle n'est pas close.
        if ($user->hasOpenServiceOrders()) {
            return redirect()->to(route('settings.index').'#delete')->withErrors([
                'delete' => 'Vous avez une commande en cours. Terminez-la ou annulez-la avant de supprimer votre compte.',
            ]);
        }

        try {
            DB::beginTransaction();
            $user = User::query()->lockForUpdate()->findOrFail($user->getKey());
            if (! $request->boolean('confirm_archive_loss') && \App\Services\ProfessionalArchive::hasDocuments($user)) {
                DB::rollBack();

                return back()->withErrors(['delete' => 'Vérifiez vos archives professionnelles et confirmez la perte d’accès avant de fermer votre compte.']);
            }
            try {
                $subscriptions->cancelForAccountDeletion($user);
            } catch (\Throwable $exception) {
                // Keep any confirmed cancellations. Account removal has not started.
                DB::commit();
                report($exception);

                return redirect()->to(route('settings.index').'#delete')->withErrors([
                    'delete' => 'La résiliation auprès de Stripe n’a pas pu être confirmée. Votre compte est conservé pour vous permettre de gérer votre abonnement. Réessayez ou contactez l’assistance.',
                ]);
            }

            // 1. Enregistrer la suppression pour audit
            $dataSummary = json_encode([
                'ads_count' => $user->ads()->count(),
                'messages_count' => $user->sentMessages()->count(),
                'reviews_given' => $user->reviewsGiven()->count(),
                'reviews_received' => $user->reviewsReceived()->count(),
                'account_type' => $user->account_type,
                'is_service_provider' => $user->is_service_provider,
            ]);

            DB::table('deleted_accounts')->insert([
                'user_id' => $user->id,
                'email' => $user->email,
                'name' => $user->name,
                'account_type' => $user->account_type ?? 'particulier',
                'reason' => $request->input('reason', 'Non spécifié'),
                'data_summary' => $dataSummary,
                'deleted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 2. Supprimer les fichiers uploadés
            $filesToDelete = array_filter([
                $user->avatar,
                $user->kbis_document,
                $user->id_document,
            ]);
            foreach ($filesToDelete as $file) {
                try {
                    if ($file && Storage::disk(config('filesystems.default', 'public'))->exists($file)) {
                        Storage::disk(config('filesystems.default', 'public'))->delete($file);
                    }
                } catch (\Exception $e) {
                    Log::warning('Impossible de supprimer le fichier lors de la suppression du compte: '.$e->getMessage());
                }
            }

            // Supprimer les images des annonces
            foreach ($user->ads as $ad) {
                if (! empty($ad->photos)) {
                    $images = is_array($ad->photos) ? $ad->photos : json_decode($ad->photos, true) ?? [];
                    foreach ($images as $image) {
                        try {
                            if (Storage::disk(config('filesystems.default', 'public'))->exists($image)) {
                                Storage::disk(config('filesystems.default', 'public'))->delete($image);
                            }
                        } catch (\Exception $e) {
                            Log::warning('Impossible de supprimer l\'image d\'annonce: '.$e->getMessage());
                        }
                    }
                }
            }

            // 3. Supprimer les données relationnelles
            ManagedEmail::where('user_id', $user->id)
                ->whereIn('status', [ManagedEmail::STATUS_PENDING, ManagedEmail::STATUS_FAILED])
                ->update(['status' => ManagedEmail::STATUS_CANCELLED]);
            $user->pushSubscriptions()->delete();
            // Annonces : celles qui portent une commande à conserver sont seulement dépubliées
            \App\Models\Ad::removeAllOf($user);

            // Transactions de points
            $user->pointTransactions()->delete();

            // Services
            $user->services()->delete();

            // Avis reçus et donnés
            $user->reviewsReceived()->delete();
            $user->reviewsGiven()->delete();

            // Détacher les badges et annonces sauvegardées
            $user->badges()->detach();
            $user->savedAds()->detach();

            // Messages envoyés
            $user->sentMessages()->delete();

            // Conversations
            Conversation::where('user1_id', $user->id)
                ->orWhere('user2_id', $user->id)
                ->delete();

            // Transactions de paiement
            $user->transactions()->delete();

            // Données pro
            if (method_exists($user, 'proClients')) {
                $user->proClients()->delete();
            }
            if (method_exists($user, 'proQuotes')) {
                $user->proQuotes()->delete();
            }
            if (method_exists($user, 'proInvoices')) {
                $user->proInvoices()->delete();
            }
            if (method_exists($user, 'proDocuments')) {
                // Supprimer les fichiers des documents pro
                foreach ($user->proDocuments as $doc) {
                    if ($doc->legacyPath() && Storage::disk(config('filesystems.default', 'public'))->exists($doc->file_path)) {
                        Storage::disk(config('filesystems.default', 'public'))->delete($doc->file_path);
                    }
                }
                $user->proDocuments()->delete();
            }
            \App\Models\ProfessionalFile::where('user_id', $user->id)->delete();
            if (method_exists($user, 'proSubscriptions')) {
                $user->proSubscriptions()->delete();
            }

            // Objets perdus
            if ($user->relationLoaded('lostItems') || method_exists($user, 'lostItems')) {
                try {
                    $user->lostItems()->delete();
                } catch (\Exception $e) {
                }
            } else {
                DB::table('lost_items')->where('user_id', $user->id)->delete();
            }

            // Signalements
            DB::table('reports')->where('reporter_id', $user->id)->delete();

            // Messages de contact
            DB::table('contact_messages')->where('user_id', $user->id)->delete();

            // Demandes de vérification
            DB::table('verification_requests')->where('user_id', $user->id)->delete();
            DB::table('identity_verifications')->where('user_id', $user->id)->delete();

            // 4. Anonymiser les données personnelles de l'utilisateur avant soft-delete
            $user->forceFill([
                'name' => 'Utilisateur supprimé',
                'email' => 'deleted_'.$user->id.'_'.time().'@deleted.local',
                'phone' => null,
                'address' => null,
                'avatar' => null,
                'bio' => null,
                'company_name' => null,
                'siret' => null,
                'kbis_document' => null,
                'id_document' => null,
                'website_url' => null,
                'social_links' => null,
                'insurance_number' => null,
                'latitude' => null,
                'longitude' => null,
                'detected_city' => null,
                'detected_country' => null,
                'provider' => null,
                'provider_id' => null,
                'remember_token' => null,
            ])->save();

            $user->delete();
            DB::commit();

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            Log::info('Compte utilisateur supprimé', ['user_id' => $user->id]);

            return redirect()->route('homepage')
                ->with('success', 'Votre compte a été supprimé. Votre profil et vos publications ne sont plus accessibles.');

        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Erreur lors de la suppression du compte', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return back()->withErrors(['delete' => 'Une erreur est survenue lors de la suppression. Veuillez réessayer ou contacter le support.']);
        }
    }
}
