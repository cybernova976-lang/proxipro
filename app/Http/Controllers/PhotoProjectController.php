<?php

namespace App\Http\Controllers;

use App\Http\Requests\SavePhotoProject;
use App\Models\PhotoProject;
use App\Models\User;
use App\Services\PhotoProjectFiles;
use App\Services\PhotoPublication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PhotoProjectController extends Controller
{
    private const PRIVATE_HEADERS = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow'];

    public function index(Request $request)
    {
        $projects = PhotoProject::where('user_id', $request->user()->id)
            ->select(['id', 'revision', 'name', 'width', 'height', 'layer_count', 'thumbnail', 'updated_at'])
            ->latest('updated_at')->orderByDesc('id')->paginate(12);

        return response()->view('pro.creations', compact('projects'), 200, self::PRIVATE_HEADERS);
    }

    public function session(Request $request, PhotoPublication $publication)
    {
        $user = $request->user();
        $project = $request->filled('project') ? PhotoProject::owned($user, $request->integer('project')) : null;

        return response()->json([
            'id' => $user->id, 'name' => $user->name, 'token' => csrf_token(),
            'targets' => $publication->destinations($user, $project),
        ], 200, self::PRIVATE_HEADERS);
    }

    public function show(Request $request, int $project)
    {
        $item = PhotoProject::owned($request->user(), $project);

        return response()->json([
            'id' => $item->id, 'name' => $item->name, 'revision' => $item->revision,
            'owner' => $item->user_id, 'manifest' => $item->manifest,
        ], 200, self::PRIVATE_HEADERS);
    }

    public function asset(Request $request, int $project, int $revision, string $asset, PhotoProjectFiles $files)
    {
        $item = PhotoProject::owned($request->user(), $project);
        $item->checkRevision($revision);

        return response($files->read($item, $asset), 200, self::PRIVATE_HEADERS + [
            'Content-Type' => $asset === 'render' ? 'image/jpeg' : 'image/png',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ]);
    }

    public function save(SavePhotoProject $request, PhotoProjectFiles $files, ?int $project = null)
    {
        $user = $request->user();
        $revision = $request->integer('revision');
        if ($project) {
            PhotoProject::owned($user, $project)->checkRevision($revision);
        } else {
            abort_if($revision !== 0, 409);
        }
        $attributes = $request->snapshot();
        $staged = $files->stage($request->file('images'), $request->file('render'));
        try {
            $item = DB::transaction(function () use ($user, $project, $revision, $attributes, $staged, $files) {
                $owner = User::lockForUpdate()->findOrFail($user->id);
                $item = $project ? PhotoProject::owned($owner, $project, true) : new PhotoProject;
                $old = $item->directory;
                if ($project) {
                    $item->checkRevision($revision);
                }
                $item->forceFill($attributes + $staged + [
                    'user_id' => $owner->id, 'revision' => $revision + 1,
                ])->saveOrFail();
                if ($old) {
                    DB::afterCommit(fn () => $files->discard($old));
                }

                return $item;
            });
        } catch (\Throwable $e) {
            $files->discard($staged['directory']);
            throw $e;
        }

        return response()->json(['id' => $item->id, 'revision' => $item->revision, 'name' => $item->name], 200, self::PRIVATE_HEADERS);
    }

    public function publish(Request $request, int $project, PhotoPublication $publication)
    {
        $data = $request->validate([
            'revision' => 'required|integer|min:1',
            'target' => 'required|in:profile,ad',
            'ad' => 'required_if:target,ad|nullable|integer|min:1',
            'caption' => 'nullable|string|max:140',
        ]);
        $url = $publication->publish(
            $request->user(), $project, $data['revision'],
            $data['target'] === 'ad' ? (int) $data['ad'] : null, $data['caption'] ?? null
        );

        return response()->json(compact('url'), 200, self::PRIVATE_HEADERS);
    }

    public function destroy(Request $request, int $project)
    {
        DB::transaction(function () use ($request, $project) {
            $item = PhotoProject::owned($request->user(), $project, true);
            $item->checkRevision($request->integer('revision'));
            $item->delete();
        });

        return redirect()->route('pro.creations.index')->with('success', 'Création supprimée. Les images publiées restent en ligne.');
    }
}
