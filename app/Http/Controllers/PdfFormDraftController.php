<?php

namespace App\Http\Controllers;

use App\Models\PdfFormDraft;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PdfFormDraftController extends Controller
{
    private const HEADERS = [
        'Cache-Control' => 'private, no-store',
        'X-Content-Type-Options' => 'nosniff',
        'X-Robots-Tag' => 'noindex, nofollow',
        'Cross-Origin-Resource-Policy' => 'same-origin',
    ];
    private const PART = 1048576;

    private function tool(Request $request): string
    {
        return $request->routeIs('editor-drafts.*') ? 'pdf-editor' : 'pdf-form';
    }

    private function account(Request $request): int
    {
        $user = $request->user();
        abort_if($user->is_active === false, 403);
        // A tab can outlive a login. Never attach its data to a new session.
        if (! $request->routeIs('form-drafts.index', 'editor-drafts.index')) {
            abort_unless($request->header('X-Form-Owner') === (string) $user->id, 403);
        }

        return $user->id;
    }

    private function owned(Request $request, string $draft, bool $lock = false): PdfFormDraft
    {
        $query = PdfFormDraft::where('user_id', $this->account($request))
            ->where('tool', $this->tool($request))
            ->where('updated_at', '>', now()->subDays(PdfFormDraft::DAYS));
        $item = ($lock ? $query->lockForUpdate() : $query)->findOrFail($draft);
        abort_if(! $item->revision && $item->created_at->lte(now()->subHour()), 404);
        abort_unless($request->header('X-Form-Revision') === (string) $item->revision, 409);

        return $item;
    }

    private function info(PdfFormDraft $item): array
    {
        return [
            'id' => $item->id, 'name' => $item->name, 'revision' => $item->revision,
            'page' => $item->page, 'count' => $item->pages, 'time' => $item->updated_at->getTimestampMs(),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $id = $this->account($request);
        $items = PdfFormDraft::where('user_id', $id)->where('revision', '>', 0)
            ->where('tool', $this->tool($request))
            ->where('updated_at', '>', now()->subDays(PdfFormDraft::DAYS))
            ->latest('updated_at')->get(['id', 'revision', 'name', 'page', 'pages', 'updated_at']);

        return response()->json([
            'owner' => $id, 'name' => $request->user()->name, 'token' => csrf_token(),
            'items' => $items->map(fn ($item) => $this->info($item)),
        ], 200, self::HEADERS);
    }

    public function create(Request $request): JsonResponse
    {
        $id = $this->account($request);
        $data = $request->validate(['name' => 'required|string|max:255', 'pages' => 'required|integer|between:1,20']);
        $data['tool'] = $this->tool($request);
        $item = DB::transaction(function () use ($id, $data) {
            User::lockForUpdate()->findOrFail($id);
            abort_if(PdfFormDraft::where('user_id', $id)->count() >= 10, 422, 'Limite de dix brouillons atteinte.');

            return PdfFormDraft::forceCreate($data + ['user_id' => $id])->refresh();
        });

        return response()->json($this->info($item), 201, self::HEADERS);
    }

    // One immutable upload per original or pasted image. Multipart requests
    // stay below the server upload limit even for a 20 MiB scan.
    public function upload(Request $request, string $draft): JsonResponse
    {
        $data = $request->validate([
            'asset' => ['required', 'string', 'regex:/^(source|[a-f0-9-]{36})$/D'],
            'part' => 'required|integer|between:0,19',
            'chunk' => 'required|file|max:1024',
        ]);
        $bytes = $request->file('chunk')->get();
        $asset = $data['asset'];
        $part = (int) $data['part'];
        abort_unless($bytes !== '' && ($asset === 'source' || Str::isUuid($asset)), 422);
        if (! $part && $asset === 'source' && $this->tool($request) === 'pdf-editor') {
            abort_unless(str_contains(substr($bytes, 0, 1024), '%PDF-'), 422);
        } elseif (! $part) {
            abort_unless(str_starts_with($bytes, "\x89PNG\r\n\x1a\n")
                || ($asset === 'source' && Str::startsWith($bytes, ['%PDF-', "\xff\xd8\xff"])), 422);
        }
        DB::transaction(function () use ($request, $draft, $asset, $part, $bytes) {
            $item = $this->owned($request, $draft, true);
            abort_if($item->revision && isset($item->answers['assets'][$asset]), 409);
            $parts = DB::table('pdf_form_parts')->where('draft_id', $draft);
            $existing = (clone $parts)->where('asset', $asset)->where('part', $part)->first();
            if ($existing) {
                abort_unless(Crypt::decryptString($existing->content) === $bytes, 409);

                return;
            }
            abort_if($parts->count() >= 160 || $parts->sum('size') + strlen($bytes) > 40 * self::PART, 413);
            DB::table('pdf_form_parts')->insert([
                'draft_id' => $draft, 'asset' => $asset, 'part' => $part,
                'size' => strlen($bytes), 'content' => Crypt::encryptString($bytes),
            ]);
        });

        return response()->json(['ok' => true], 200, self::HEADERS);
    }

    public function save(Request $request, string $draft): JsonResponse
    {
        $raw = $request->input('payload');
        abort_unless(is_string($raw) && strlen($raw) <= self::PART, 422);
        $data = json_decode($raw, true, 32);
        abort_unless(is_array($data), 422);
        Validator::make($data, [
            'version' => 'required|integer|in:1',
            'position' => 'required|array:page,zoom,serial,ink,defaultSize,selected,sideHidden,guides,railHidden,x,y',
            'position.page' => 'required|integer|min:0',
            'position.zoom' => 'required|numeric|between:1,4',
            'position.serial' => 'required|integer|min:0',
            'position.x' => 'required|numeric|between:0,1',
            'position.y' => 'required|numeric|between:-100,100',
            'values' => 'present|array|list|max:5000', 'colors' => 'present|array|list|max:5000',
            'formats' => 'present|array|list|max:5000', 'marks' => 'present|array|list|max:1500',
            'assets' => 'required|array|max:120',
        ])->validate();
        // Keep the optional, bounded preview in the same encrypted revision.
        // An invalid preview must not prevent saving the user's work.
        unset($data['thumbnail']);
        $thumbnail = $this->validThumbnail($request->input('thumbnail'));
        if ($thumbnail !== null) {
            $data['thumbnail'] = $thumbnail;
        }
        $editor = $this->tool($request) === 'pdf-editor';
        $types = $editor ? ['edit', 'fallback'] : ['text', 'tick', 'cross', 'photo', 'sign'];
        $references = ['source'];
        foreach ($data['marks'] as $mark) {
            abort_unless(is_array($mark) && in_array($mark['type'] ?? null, $types, true), 422);
            if ($editor) {
                $edit = $mark['edit'] ?? null;
                abort_unless(is_array($edit) && in_array($edit['kind'] ?? null, ['print', 'handwriting', 'image', 'signature', 'logo'], true)
                    && is_string($edit['text'] ?? null) && mb_strlen($edit['text']) <= 3000, 422);
                foreach (['x', 'y', 'w', 'h'] as $key) {
                    abort_unless(is_numeric($edit[$key] ?? null) && $edit[$key] >= 0 && $edit[$key] <= 20000, 422);
                }
                abort_unless($edit['w'] > 0 && $edit['h'] > 0, 422);
            }
            if ($editor ? ($mark['value'] ?? null) !== true : in_array($mark['type'], ['photo', 'sign'], true)) {
                abort_unless(is_string($mark['value'] ?? null) && Str::isUuid($mark['value']), 422);
                $references[] = $mark['value'];
            }
        }
        abort_if(array_diff($references, array_keys($data['assets'])) || array_diff(array_keys($data['assets']), $references), 422);

        $item = DB::transaction(function () use ($request, $draft, $data) {
            $item = $this->owned($request, $draft, true);
            abort_if($data['position']['page'] >= $item->pages, 422);
            foreach ($data['marks'] as $mark) {
                abort_unless(is_int($mark['page'] ?? null) && $mark['page'] >= 0 && $mark['page'] < $item->pages, 422);
            }
            $parts = DB::table('pdf_form_parts')->where('draft_id', $draft);
            $uploaded = (clone $parts)->orderBy('part')->get(['asset', 'part', 'size'])->groupBy('asset');
            foreach ($data['assets'] as $asset => $size) {
                $chunks = $uploaded->get($asset);
                abort_unless(is_int($size) && $size > 0 && $chunks && (int) $chunks->sum('size') === $size, 422);
                foreach ($chunks as $i => $chunk) {
                    abort_unless((int) $chunk->part === $i && (int) $chunk->size === min(self::PART, $size - $i * self::PART), 422);
                }
            }
            // The previous revision stays readable until every upload has arrived.
            $item->forceFill(['answers' => $data, 'page' => $data['position']['page'], 'revision' => $item->revision + 1])->save();
            $parts->whereNotIn('asset', array_keys($data['assets']))->delete();

            return $item;
        });

        return response()->json($this->info($item), 200, self::HEADERS);
    }

    private function validThumbnail(mixed $value): ?string
    {
        $prefix = 'data:image/jpeg;base64,';
        if (! is_string($value) || strlen($value) > 65536 || ! str_starts_with($value, $prefix)) {
            return null;
        }
        $bytes = base64_decode(substr($value, strlen($prefix)), true);
        $image = $bytes ? @getimagesizefromstring($bytes) : false;
        if (! $image || $image[2] !== IMAGETYPE_JPEG || max($image[0], $image[1]) > 260) {
            return null;
        }

        return $prefix.base64_encode($bytes);
    }

    public function thumbnail(Request $request, string $draft): JsonResponse
    {
        $item = $this->owned($request, $draft);
        abort_unless($item->revision, 404);
        $data = $item->answers;

        return response()->json([
            'thumbnail' => $this->validThumbnail($data['thumbnail'] ?? null),
            'size' => $data['assets']['source'],
        ], 200, self::HEADERS);
    }

    public function show(Request $request, string $draft): JsonResponse
    {
        $item = $this->owned($request, $draft);
        abort_unless($item->revision, 404);

        $data = $item->answers;
        unset($data['thumbnail']);

        return response()->json($this->info($item) + ['payload' => $data], 200, self::HEADERS);
    }

    public function download(Request $request, string $draft, string $asset): StreamedResponse
    {
        $item = $this->owned($request, $draft);
        abort_unless(isset($item->answers['assets'][$asset]), 404);

        return response()->streamDownload(function () use ($draft, $asset) {
            $parts = DB::table('pdf_form_parts')->where('draft_id', $draft)->where('asset', $asset)
                ->orderBy('part')->lazy(1);
            foreach ($parts as $part) {
                echo Crypt::decryptString($part->content);
            }
        }, 'formulaire.bin', self::HEADERS + ['Content-Type' => 'application/octet-stream']);
    }

    public function destroy(Request $request, string $draft): JsonResponse
    {
        DB::transaction(fn () => $this->owned($request, $draft, true)->delete());

        return response()->json(['deleted' => true], 200, self::HEADERS);
    }
}
