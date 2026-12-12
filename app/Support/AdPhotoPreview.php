<?php

namespace App\Support;

use App\Models\Ad;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/** Un seul format de liste par annonce. La fiche conserve la photo d'origine. */
final class AdPhotoPreview
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    public static function photos(Ad $ad): array
    {
        $photos = $ad->photos;
        if (is_string($photos)) {
            $photos = json_decode($photos, true);
        }

        return array_map('trim', array_values(array_filter(is_array($photos) ? $photos : [],
            fn ($photo) => is_string($photo) && trim($photo) !== '')));
    }

    public static function path(Ad $ad): ?string
    {
        $path = self::photos($ad)[0] ?? '';

        return preg_match('~\Aads/[a-zA-Z0-9_-]+\.(png|jpe?g|webp)\z~i', $path) ? $path : null;
    }

    public static function version(string $path): string
    {
        return substr(hash('sha256', 'list-720-v1:'.$path), 0, 16);
    }

    public static function url(Ad $ad): ?string
    {
        if ($ad->visibility !== 'public' || $ad->status !== 'active' || ! ($path = self::path($ad))) {
            return null;
        }

        return route('ads.preview', ['id' => $ad->id, 'version' => self::version($path)]);
    }

    public static function render(string $path): ?string
    {
        if (! function_exists('imagewebp')) {
            return null;
        }

        // Pas de données binaires dans le cache SQL. Réutiliser aussi la décision
        // de servir l'original si le format ou les dimensions ne conviennent pas.
        $preview = Cache::store('file')->remember('ad-preview:'.self::version($path), now()->addDay(), function () use ($path) {
            $stream = Storage::disk(config('filesystems.default'))->readStream($path);
            if (! is_resource($stream)) {
                return '';
            }
            try {
                $bytes = stream_get_contents($stream, self::MAX_BYTES + 1);
            } finally {
                fclose($stream);
            }

            if (! $bytes || strlen($bytes) > self::MAX_BYTES) {
                return '';
            }
            $info = @getimagesizefromstring($bytes);
            if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
                return '';
            }
            [$width, $height] = $info;
            if (min($width, $height) < 1 || $width * $height > 12_500_000) {
                return '';
            }
            // Conserver l'orientation native des photos de téléphone avec EXIF.
            if ($info[2] === IMAGETYPE_JPEG && str_contains($bytes, "Exif\0\0")) {
                return '';
            }
            $source = @imagecreatefromstring($bytes);
            if (! $source) {
                return '';
            }
            $scale = min(1, 720 / max($width, $height));
            $w = max(1, (int) round($width * $scale));
            $h = max(1, (int) round($height * $scale));
            $target = imagecreatetruecolor($w, $h);
            imagealphablending($target, false);
            imagesavealpha($target, true);
            imagecopyresampled($target, $source, 0, 0, 0, 0, $w, $h, $width, $height);
            ob_start();
            try {
                $encoded = imagewebp($target, null, 81) ? ob_get_contents() : '';
            } finally {
                ob_end_clean();
            }

            return strlen($encoded) < strlen($bytes) ? $encoded : '';
        });

        return $preview ?: null;
    }
}
