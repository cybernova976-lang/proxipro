<?php

namespace App\Services;

use App\Models\Ad;
use App\Models\PhotoProject;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PhotoPublication
{
    public function __construct(private PhotoProjectFiles $files) {}

    private function profileAllowed(User $user): bool
    {
        return $user->isServiceProvider() && $user->hasPublicProfile() && $user->is_active
            && ! in_array($user->id, Ad::hiddenAuthorIds(), true);
    }

    private function ads(User $user)
    {
        return Ad::marketplaceActive()->excludingHiddenAuthors()->where('user_id', $user->id);
    }

    public function destinations(User $user, ?PhotoProject $project): array
    {
        $copies = $project?->publications ?? [];
        $slots = $user->professionalRealizations()->pluck('photo_path');
        $replace = isset($copies['profile']) && $slots->containsStrict($copies['profile']);
        $max = $user->maxPhotosPerAd();

        return [
            'profile' => $this->profileAllowed($user),
            'provider' => $user->isServiceProvider(),
            'offer' => $user->canPublishProfessionalOffer(),
            'replace' => $replace,
            'full' => ! $replace && $slots->count() >= 6,
            'ads' => $this->ads($user)->latest('id')->get(['id', 'title', 'photos', 'visibility'])->map(function ($ad) use ($copies, $max) {
                $photos = $ad->photos ?? [];
                $replace = in_array($copies['ad'.$ad->id] ?? '', $photos, true);

                return [
                    'id' => $ad->id, 'title' => $ad->title, 'replace' => $replace,
                    'full' => ! $replace && count($photos) >= $max,
                    'limited' => $ad->visibility === 'pro_targeted',
                ];
            }),
        ];
    }

    // Existing ads keep their current audience and all unrelated photos.
    // A new ad still goes through AdController::store and its normal checks.
    public function publish(User $owner, int $id, int $revision, int|Ad|null $destination, ?string $caption = null): string
    {
        $snapshot = PhotoProject::owned($owner, $id);
        $snapshot->checkRevision($revision);
        $image = $this->files->read($snapshot, 'render');
        $disk = Storage::disk(config('filesystems.default'));
        $written = $previous = null;
        try {
            $url = DB::transaction(function () use ($owner, $id, $revision, $destination, $caption, $image, $disk, &$written, &$previous) {
                $user = User::lockForUpdate()->findOrFail($owner->id);
                abort_unless($user->is_active, 403);
                $project = PhotoProject::owned($user, $id, true);
                $project->checkRevision($revision);
                $copies = $project->publications ?? [];
                $filename = Str::uuid().'.jpg';

                if ($destination === null) {
                    abort_unless($this->profileAllowed($user), 403, 'Un profil prestataire public est nécessaire.');
                    $key = 'profile';
                    $gallery = $user->professionalRealizations()->lockForUpdate()->get();
                    $slot = isset($copies[$key]) ? $gallery->firstWhere('photo_path', $copies[$key]) : null;
                    if (! $slot && $gallery->count() >= 6) {
                        throw ValidationException::withMessages(['profile' => 'Votre galerie contient déjà six réalisations. Libérez une place sur votre profil.']);
                    }
                    $previous = $slot?->photo_path;
                    $path = 'professional-realizations/'.$user->id.'/'.$filename;
                    $slot ??= $user->professionalRealizations()->make(['position' => $gallery->max('position') + 1]);
                    $slot->photo_path = $path;
                    $slot->caption = $caption ?? $slot->caption;
                    $slot->saveOrFail();
                    $url = route('profile.public', $user->id).'#profile-realizations';
                } else {
                    if ($destination instanceof Ad) {
                        abort_if($destination->exists || (int) $destination->user_id !== $user->id, 403);
                        $ad = $destination;
                        $ad->saveOrFail();
                    } else {
                        $ad = $this->ads($user)->lockForUpdate()->findOrFail($destination);
                    }
                    $key = 'ad'.$ad->id;
                    $photos = $ad->photos ?? [];
                    $oldIndex = isset($copies[$key]) ? array_search($copies[$key], $photos, true) : false;
                    if ($oldIndex !== false) {
                        $previous = $photos[$oldIndex];
                        unset($photos[$oldIndex]);
                    }
                    if (count($photos) >= $user->maxPhotosPerAd()) {
                        throw ValidationException::withMessages(['photos' => 'Cette annonce a atteint sa limite de photos. Retirez une photo avant de continuer.']);
                    }
                    $path = 'ads/'.$filename;
                    $ad->photos = [$path, ...array_values($photos)];
                    $ad->saveOrFail();
                    $url = route('ads.show', $ad);
                }

                $written = $path;
                if (! $disk->put($path, $image, ['ContentType' => 'image/jpeg'])) {
                    throw new \RuntimeException('Impossible de publier l’image.');
                }
                $copies[$key] = $path;
                $project->publications = $copies;
                $project->saveOrFail();

                return $url;
            });
        } catch (\Throwable $e) {
            if ($written) {
                $this->remove($written);
            }
            throw $e;
        }
        if ($previous) {
            DB::afterCommit(fn () => $this->remove($previous));
        }

        return $url;
    }

    private function remove(string $path): void
    {
        try {
            Storage::disk(config('filesystems.default'))->delete($path);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
