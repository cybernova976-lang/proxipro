<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ProfileShareKit;
use App\Services\ProfileViewCounter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * « Me faire connaître » : le kit de partage du prestataire (lien, QR code,
 * affichette à imprimer, message prêt à envoyer).
 */
class ProShareKitController extends Controller
{
    public function show(ProfileShareKit $kit, ProfileViewCounter $views)
    {
        $user = $this->provider();

        if (! $user->hasPublicProfile()) {
            return view('pro.share-kit', ['user' => $user, 'kit' => null]);
        }

        return view('pro.share-kit', [
            'user' => $user,
            'kit' => $this->kitData($user, $kit),
            // Mesuré, jamais estimé : la vue ne l'affiche que s'il y a eu des visites.
            'qrVisits' => $views->countFromQrCode($user),
        ]);
    }

    /** Affichette A4 à imprimer : nom, métier, QR code. */
    public function poster(ProfileShareKit $kit)
    {
        $user = $this->provider();

        if (! $user->hasPublicProfile()) {
            return redirect()->route('pro.share-kit');
        }

        $pdf = Pdf::loadView('pro.share-kit-poster', ['kit' => $this->kitData($user, $kit)]);
        $pdf->setPaper('a4');
        // Seuls les caractères utilisés sont embarqués : environ 20 Ko au lieu de 880 Ko,
        // un fichier qui s'envoie sans peine à un imprimeur ou par WhatsApp.
        $pdf->setOption('isFontSubsettingEnabled', true);

        return $pdf->download('Affichette-Prokejem-'.(Str::slug($kit->displayName($user)) ?: 'profil').'.pdf');
    }

    /** @return array{name: string, trade: ?string, city: ?string, url: string, shortUrl: string, message: string, qrSvg: string} */
    private function kitData(User $user, ProfileShareKit $kit): array
    {
        $user->loadMissing('services');
        $url = $kit->profileUrl($user);

        return [
            'name' => $kit->displayName($user),
            'trade' => $kit->trade($user),
            'city' => filled($user->city) ? trim((string) $user->city) : null,
            'url' => $url,
            // Adresse lisible, sans « https:// », pour qui préfère la taper.
            'shortUrl' => preg_replace('#^https?://#', '', $url),
            'message' => $kit->clientMessage($user),
            'qrSvg' => $kit->qrSvg($user),
        ];
    }

    /** Le kit est un outil de prestataire : les autres membres retournent à l'accueil Pro. */
    private function provider(): User
    {
        $user = Auth::user();

        if (! $user->isProfessionnel() && ! $user->isServiceProvider()) {
            throw new HttpResponseException(
                redirect()->route('pro.dashboard')
                    ->with('warning', 'Cette page est réservée aux prestataires. Inscrivez-vous comme prestataire pour partager votre profil.')
            );
        }

        return $user;
    }
}
