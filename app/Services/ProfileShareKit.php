<?php

namespace App\Services;

use App\Models\User;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Kit de partage du prestataire : son lien, son QR code et les textes prêts à envoyer.
 *
 * Le QR code est dessiné en SVG à partir de la matrice : aucune extension
 * d'image n'est nécessaire, et le même dessin sert à l'écran et dans le PDF.
 */
class ProfileShareKit
{
    /** Marge blanche autour du code, en modules : sans elle, un téléphone ne le lit pas. */
    private const QUIET_ZONE = 4;

    /**
     * Côté d'un module, en unités du dessin. Le dessin est tracé à sa taille réelle
     * (largeur = viewBox) : le moteur PDF n'applique pas l'échelle d'un viewBox.
     */
    private const MODULE = 10;

    /** Adresse publique du profil, celle que le prestataire copie et envoie. */
    public function profileUrl(User $user): string
    {
        return route('profile.public', $user->id);
    }

    /**
     * Adresse portée par le QR code : la même page, avec la marque qui permet
     * de compter les visiteurs arrivés par le code (voir ProfileViewCounter).
     */
    public function qrUrl(User $user): string
    {
        return route('profile.public', ['id' => $user->id, 'via' => ProfileViewCounter::SOURCE_QR]);
    }

    /** Nom affiché : la raison sociale si elle existe, sinon le nom du membre. */
    public function displayName(User $user): string
    {
        return trim((string) ($user->company_name ?: $user->name));
    }

    /** Métier affiché, s'il est renseigné. */
    public function trade(User $user): ?string
    {
        $trade = trim((string) ($user->profession ?: ($user->services->first()?->subcategory ?? '')));

        return $trade !== '' ? $trade : null;
    }

    /** Message à envoyer à ses clients (WhatsApp, SMS, e-mail). */
    public function clientMessage(User $user): string
    {
        return 'Bonjour, je suis sur Prokejem. Vous y trouverez mes prestations et vous pourrez me contacter directement : '
            .$this->profileUrl($user);
    }

    /** QR code du profil, en SVG. */
    public function qrSvg(User $user): string
    {
        return $this->svg($this->qrUrl($user));
    }

    /** Dessine le QR code d'un texte : fond blanc, modules sombres, marge comprise. */
    public function svg(string $data, string $label = 'QR code du profil'): string
    {
        $qrCode = new QRCode(new QROptions([
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => self::QUIET_ZONE,
        ]));
        $qrCode->addByteSegment($data);

        $rows = $qrCode->getQRMatrix()->getMatrix(true);
        $module = self::MODULE;
        $size = count($rows) * $module;
        $last = count($rows) - 1;
        $path = '';

        // Une suite de modules sombres sur une même ligne devient un seul rectangle.
        foreach ($rows as $y => $row) {
            $start = null;
            foreach ($row as $x => $dark) {
                if ($dark && $start === null) {
                    $start = $x;
                }
                $endOfRun = $start !== null && (! $dark || $x === $last);
                if ($endOfRun) {
                    $length = (($dark ? $x + 1 : $x) - $start) * $module;
                    $path .= 'M'.($start * $module).' '.($y * $module).'h'.$length.'v'.$module.'h-'.$length.'z';
                    $start = null;
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$size.' '.$size.'" width="'.$size.'" height="'.$size.'" shape-rendering="crispEdges" role="img" aria-label="'.e($label).'">'
            .'<rect width="'.$size.'" height="'.$size.'" fill="#ffffff"/>'
            .'<path d="'.$path.'" fill="#0f172a"/>'
            .'</svg>';
    }
}
