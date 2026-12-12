<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Support\AdPhotoPreview;

class AdPhotoPreviewController extends Controller
{
    public function __invoke(int $id, string $version)
    {
        // Vérifier la visibilité avant chaque lecture du cache. Aucun chemin
        // de stockage ni aucune URL externe ne provient de la requête.
        $ad = Ad::marketplaceActive()->excludingHiddenAuthors()
            ->where('visibility', 'public')
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->findOrFail($id, ['id', 'photos']);
        $path = AdPhotoPreview::path($ad);
        abort_unless($path && hash_equals(AdPhotoPreview::version($path), $version), 404);

        try {
            $preview = AdPhotoPreview::render($path);
        } catch (\Throwable $e) {
            report($e);
            $preview = null;
        }

        if (! $preview) {
            return redirect()->away(storage_url($path))->header('Cache-Control', 'private, no-store');
        }

        return response($preview, 200, [
            'Content-Type' => 'image/webp',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=900',
        ]);
    }
}
