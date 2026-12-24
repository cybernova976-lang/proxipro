<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DocumentAccess;
use App\Services\EInvoicing\TransferCsv;
use App\Support\ProDocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProTransferController extends Controller
{
    private function owner(Request $request): User
    {
        $user = $request->user();
        abort_unless($user->isProfessionnel() || $user->isServiceProvider(), 403);

        return $user;
    }

    private function screen(User $user, array $preview = [])
    {
        $files = DB::table('pro_legacy_files')->where('user_id', $user->id)->latest('id')
            ->paginate(10, ['id', 'label', 'created_at'])->through(function ($item) {
                $item->label = Crypt::decryptString($item->label);

                return $item;
            });

        return response()->view('pro.einvoices.transfer', $preview + [
            'files' => $files, 'readonly' => DocumentAccess::for($user)['readonly'],
            'last' => ProDocumentNumber::last($user->id, 'invoice'),
            'catalog' => DB::table('pro_catalog_items')->where('user_id', $user->id)->count(),
            'clients' => DB::table('pro_clients')->where('provider_id', $user->id)->count(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request)
    {
        return $this->screen($this->owner($request));
    }

    public function preview(Request $request)
    {
        $user = $this->owner($request);
        $data = $request->validate(['type' => 'required|in:catalog,clients', 'csv' => 'required|file|max:1024']);
        $type = $data['type'];
        $rows = TransferCsv::parse($data['csv']->getRealPath(), $type);
        $preview = TransferCsv::classify($user, $type, $rows);
        $valid = array_column(array_filter($preview, fn ($item) => ! $item['duplicate']), 'data');
        $token = (string) Str::uuid();
        if ($valid) {
            Cache::put('transfer:'.$user->id.':'.$token, Crypt::encrypt([$type, $valid]), now()->addMinutes(10));
        }

        return $this->screen($user, compact('preview', 'token', 'type', 'valid'));
    }

    public function store(Request $request)
    {
        $user = $this->owner($request);
        $data = $request->validate(['token' => 'required|uuid']);
        $key = 'transfer:'.$user->id.':'.$data['token'];
        $preview = Cache::get($key);
        if (! $preview) {
            throw ValidationException::withMessages(['csv' => 'Cet aperçu a expiré ou a déjà été importé. Sélectionnez à nouveau le fichier.']);
        }
        [$type, $rows] = Crypt::decrypt($preview);
        $count = TransferCsv::apply($user, $type, $rows);
        Cache::forget($key);

        return to_route('pro.einvoices.transfer')->with('success', $count.' ligne(s) ajoutée(s). Aucun doublon remplacé.');
    }

    public function csv(Request $request, string $type)
    {
        $user = $this->owner($request);
        $template = $request->boolean('modele');

        return response()->streamDownload(fn () => TransferCsv::export($user, $type, $template),
            ($template ? 'modele-' : '').$type.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function archive(Request $request)
    {
        $user = $this->owner($request);
        $data = $request->validate(['label' => 'required|string|max:100', 'pdf' => 'required|file|mimes:pdf|max:5120']);
        $bytes = $data['pdf']->get();
        if (! str_starts_with($bytes, '%PDF-') || ! str_contains(substr($bytes, -1024), '%%EOF')) {
            throw ValidationException::withMessages(['pdf' => 'Le PDF semble incomplet. Vérifiez le fichier.']);
        }
        $digest = hash('sha256', $bytes);
        $label = Str::squish($data['label']);
        $key = hash('sha256', Str::lower($label));
        DB::transaction(function () use ($user, $label, $key, $digest, $bytes) {
            User::lockForUpdate()->findOrFail($user->id);
            if (DB::table('pro_legacy_files')->where('user_id', $user->id)
                ->where(fn ($q) => $q->where('key', $key)->orWhere('digest', $digest))->exists()) {
                throw ValidationException::withMessages(['pdf' => 'Cette référence ou ce PDF existe déjà dans vos anciennes pièces.']);
            }
            DB::table('pro_legacy_files')->insert([
                'user_id' => $user->id, 'key' => $key, 'digest' => $digest, 'label' => Crypt::encryptString($label),
                'content' => Crypt::encryptString(base64_encode($bytes)), 'created_at' => now(),
            ]);
        });

        return to_route('pro.einvoices.transfer')->with('success', 'Ancienne pièce conservée. Aucun numéro attribué.');
    }

    public function download(Request $request, int $id)
    {
        $file = DB::table('pro_legacy_files')->where('user_id', $this->owner($request)->id)->where('id', $id)->first();
        abort_unless($file, 404);
        $bytes = base64_decode(Crypt::decryptString($file->content), true);
        abort_unless($bytes !== false && hash_equals($file->digest, hash('sha256', $bytes)), 409);

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="archive-'.$id.'.pdf"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
