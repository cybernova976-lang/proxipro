<?php

namespace App\Services;

use App\Models\ElectronicDocument;
use App\Models\ProfessionalFile;
use App\Models\ProDocument;
use App\Models\ProInvoice;
use App\Models\ProQuote;
use App\Models\ToolDocument;
use App\Models\User;
use App\Services\EInvoicing\InvoiceBundle;
use Barryvdh\DomPDF\Facade\Pdf;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ProfessionalArchive
{
    private const SIZE = 5;

    public const CATEGORIES = [
        'invoice' => 'Factures et avoirs Pro',
        'quote' => 'Devis Pro',
        'tools' => 'Devis et factures de Prokejem Outils',
    ];

    public static function hasDocuments(User $user): bool
    {
        return self::owners([$user->id]) !== [];
    }

    public static function owners(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $query = ElectronicDocument::select('user_id')->where('scope', 'member')->whereIn('user_id', $ids);
        foreach ([ProInvoice::class, ProQuote::class, ToolDocument::class, ProDocument::class, ProfessionalFile::class] as $class) {
            $query->union($class::select('user_id')->whereIn('user_id', $ids));
        }

        return $query->toBase()->pluck('user_id')->all();
    }

    private static function sources(string $kind): Builder
    {
        return match ($kind) {
            'invoice' => ProInvoice::whereNotNull('finalized_at')->where('status', '!=', 'draft'),
            'quote' => ProQuote::whereNotNull('issued_at')->where('status', '!=', 'draft'),
            'tools' => ToolDocument::whereNotNull('user_id')->where('is_draft', false)
                ->whereIn('kind', ['invoice', 'quote'])->where(fn ($q) => $q->where('is_free', true)->orWhereNotNull('paid_at')),
            default => abort(404),
        };
    }

    private static function owned(User $user, string $kind): Builder
    {
        return self::sources($kind)->where('user_id', $user->id)->orderBy('id');
    }

    public static function inventory(User $user): array
    {
        $groups = [];
        foreach (self::CATEGORIES as $kind => $label) {
            $groups[$kind] = self::owned($user, $kind)->get(['id', 'created_at'])->chunk(self::SIZE)->reverse();
        }

        return $groups;
    }

    /** Do not send an email, consume an allowance or assign a new number here. */
    private static function freeze(User $user, string $kind, string $id, ?string $bytes = null, string $origin = 'generated'): ProfessionalFile
    {
        $key = ProfessionalFile::keyFor($user->id, $kind, $id);
        if ($file = ProfessionalFile::where($key)->first()) {
            return $file;
        }
        if ($bytes === null) {
            $source = self::owned($user, $kind)->findOrFail($id);
            $pdf = match ($kind) {
                'invoice' => Pdf::loadView('pro.invoice-pdf', ['invoice' => $source->load('client', 'quote'), 'user' => $user]),
                'quote' => Pdf::loadView('pro.quote-pdf', ['quote' => $source->load('client'), 'user' => $user]),
                'tools' => ToolPdf::render($source),
            };
            $bytes = $pdf->setPaper('a4')->output();
        }
        if (! str_starts_with($bytes, '%PDF-')) {
            throw new DomainException('Impossible de créer une copie PDF valide.');
        }

        return DB::transaction(function () use ($user, $kind, $id, $key, $origin, $bytes) {
            User::lockForUpdate()->findOrFail($user->id);
            self::owned($user, $kind)->findOrFail($id, ['id']);

            return ProfessionalFile::preserve($key, $origin, $bytes);
        });
    }

    /** An unavailable copy must not turn a successful download into a failed business operation. */
    public static function capture(ProInvoice|ProQuote|ToolDocument $source, string $bytes, string $origin): void
    {
        if (! $source->user_id || $source instanceof ToolDocument && ! $source->canDownload()
            || $source instanceof ProInvoice && ! $source->isIssued()
            || $source instanceof ProQuote && (! $source->issued_at || $source->status === 'draft')) {
            return;
        }
        $kind = match (true) {
            $source instanceof ProInvoice => 'invoice',
            $source instanceof ProQuote => 'quote',
            default => 'tools',
        };
        try {
            self::freeze(User::findOrFail($source->user_id), $kind, (string) $source->id, $bytes, $origin);
        } catch (Throwable $e) {
            self::failure($kind, $source->id, $e);
        }
    }

    private static function failure(string $kind, string $id, Throwable $error): void
    {
        Log::error('Échec de copie professionnelle', ['kind' => $kind, 'id' => $id, 'error_type' => $error::class]);
    }

    private static function missing(string $kind): Builder
    {
        $cast = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true) ? 'CHAR' : 'TEXT';
        $query = $kind === 'upload' ? ProDocument::where('file_path', 'like', 'private/%') : self::sources($kind);
        $table = $query->getModel()->getTable();

        return $query->whereIn('user_id', User::select('id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('professional_files')
                ->whereColumn('professional_files.user_id', "$table.user_id")->where('kind', $kind)
                ->whereRaw("professional_files.source_key = CAST($table.id AS $cast)"));
    }

    /** Bounded recovery of documents which were never downloaded or predate this feature. */
    public static function catchUp(int $limit): array
    {
        $copied = $failed = 0;
        foreach (array_keys(self::CATEGORIES) as $kind) {
            $missing = self::missing($kind)->orderBy('id')->limit($limit)->get(['id', 'user_id']);
            foreach ($missing as $source) {
                try {
                    self::freeze(User::findOrFail($source->user_id), $kind, (string) $source->id)->bytes();
                    $copied++;
                } catch (Throwable $e) {
                    self::failure($kind, $source->id, $e);
                    $failed++;
                }
            }
        }

        return compact('copied', 'failed');
    }

    public static function missingPdfs(): int
    {
        return array_sum(array_map(fn ($kind) => self::missing($kind)->count(), array_keys(self::CATEGORIES)));
    }

    /** Read actual bytes, one file at a time. Never regenerate a damaged copy. */
    public static function check(): array
    {
        $copies = $originals = $failed = 0;
        foreach (ProfessionalFile::query()->lazyById(1) as $file) {
            try {
                $file->bytes();
                $copies++;
            } catch (Throwable $e) {
                self::failure('private', $file->id, $e);
                $failed++;
            }
        }
        foreach (ElectronicDocument::where('scope', 'member')->lazyById(1) as $doc) {
            try {
                $doc->bytes();
                $doc->verifiedXml();
                $doc->verifyOriginalEvent();
                foreach ($doc->events()->lazyById(50) as $event) {
                    $event->getAttribute('proof');
                }
                $originals++;
            } catch (Throwable $e) {
                self::failure('electronic', $doc->id, $e);
                $failed++;
            }
        }
        $missing = self::missingPdfs() + self::missing('upload')->count();
        $result = compact('copies', 'originals', 'failed', 'missing');
        DB::table('professional_archive_checks')->insert(['checked_at' => now('UTC')] + $result);

        return $result;
    }

    public static function bundle(User $user, string $kind, string $first): string
    {
        $query = self::owned($user, $kind);
        if ($kind !== 'tools') {
            abort_unless(ctype_digit($first) && strlen($first) <= 18, 404);
        } else {
            abort_unless(\Illuminate\Support\Str::isUuid($first), 404);
        }
        $sources = $query->where('id', '>=', $first)->limit(self::SIZE)->get();
        abort_unless((string) $sources->first()?->id === $first, 404);

        return InvoiceBundle::pack(function (callable $write) use ($sources, $user, $kind) {
            $items = [];
            foreach ($sources as $source) {
                $file = self::freeze($user, $kind, (string) $source->id);
                $name = $kind.'-'.$source->id.'.pdf';
                $write($name, $file->bytes());
                $items[$name] = [
                    'reference' => match ($kind) {
                        'invoice' => $source->invoice_number,
                        'quote' => $source->quote_number,
                        'tools' => $source->payload['number'] ?? null,
                    },
                    'copie_le' => $file->created_at->toIso8601String(),
                    'origine' => match ($file->origin) {
                        'download' => 'PDF préparé pour téléchargement',
                        'email' => 'PDF préparé pour envoi',
                        default => 'Copie générée à partir du dossier',
                    },
                ];
            }
            $write('inventaire.json', json_encode($items, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        });
    }
}
