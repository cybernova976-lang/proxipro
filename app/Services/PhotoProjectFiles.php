<?php

namespace App\Services;

use App\Models\PhotoProject;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PhotoProjectFiles
{
    // Production shares a durable object store with public media. Only
    // ciphertext goes there. Never use public URLs for project assets.
    private function disk()
    {
        return Storage::disk(config('filesystems.default') === 's3' ? 's3' : 'local');
    }

    private function write(string $key, string $contents): void
    {
        if (! $this->disk()->put($key, Crypt::encryptString($contents))) {
            throw new \RuntimeException('Échec du stockage de la création.');
        }
    }

    public function read(PhotoProject $project, string $asset): string
    {
        abort_unless(in_array($asset, ['base', 'render', ...$project->manifest['assets']], true), 404);
        $data = $this->disk()->get($project->directory.'/'.$asset);
        abort_unless(is_string($data), 503, 'Image momentanément indisponible.');

        return Crypt::decryptString($data);
    }

    public function discard(string $directory): void
    {
        if (! preg_match('~^photo-projects/[0-9a-f-]{36}$~D', $directory)) {
            return;
        }
        try {
            if (! $this->disk()->deleteDirectory($directory)) {
                throw new \RuntimeException('Impossible de retirer les fichiers privés.');
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // Only a flattened, re-encoded JPEG can ever be copied into public
    // storage. Discard metadata and any trailing bytes from the upload.
    private function jpeg(\GdImage $image, int $quality): string
    {
        ob_start();
        try {
            if (! imagejpeg($image, null, $quality)) {
                throw new \RuntimeException('Encodage impossible.');
            }

            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    public function stage(array $images, $render): array
    {
        $full = @imagecreatefromjpeg($render->getRealPath());
        if (! $full) {
            throw ValidationException::withMessages(['render' => 'Aperçu illisible.']);
        }
        $scale = min(1, 420 / max(imagesx($full), imagesy($full)));
        $small = imagescale($full, max(1, (int) round(imagesx($full) * $scale)), max(1, (int) round(imagesy($full) * $scale)));
        $thumbnail = base64_encode($this->jpeg($small, 82));
        $jpeg = $this->jpeg($full, 94);
        if (strlen($jpeg) > 5 * 1024 * 1024) {
            $jpeg = $this->jpeg($full, 80);
        }
        if (strlen($jpeg) > 5 * 1024 * 1024) {
            throw ValidationException::withMessages(['render' => 'Réduisez les dimensions du visuel avant de le publier.']);
        }
        unset($full, $small);

        $directory = 'photo-projects/'.Str::uuid();
        try {
            $this->write($directory.'/render', $jpeg);
            foreach ($images as $key => $image) {
                $this->write($directory.'/'.$key, $image->get());
            }
        } catch (\Throwable $e) {
            $this->discard($directory);
            throw $e;
        }

        return compact('directory', 'thumbnail');
    }
}
