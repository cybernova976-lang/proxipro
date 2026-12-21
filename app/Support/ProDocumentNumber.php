<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class ProDocumentNumber
{
    public static function last(int $userId, string $kind): int
    {
        return (int) DB::table('pro_document_sequences')->where('user_id', $userId)
            ->where('document_type', $kind)->where('year', now()->year)->value('last_number');
    }

    // Conserver le numéro invité tel quel. Seul un compte sans série peut en reprendre le compteur.
    public static function adoptGuest(int $userId, string $kind, string $number): void
    {
        $prefix = $kind === 'quote' ? 'DEV' : 'FAC';
        if (preg_match('/^'.$prefix.'-'.now()->year.'-G[A-F0-9]{12}-(\d{4,9})$/D', $number, $parts)) {
            self::initialize($userId, $kind, now()->year, (int) $parts[1]);
        }
    }

    private static function initialize(int $userId, string $kind, int $year, int $previous): void
    {
        DB::table('pro_document_sequences')->insertOrIgnore([
            'user_id' => $userId, 'document_type' => $kind, 'year' => $year,
            'last_number' => $previous, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function next(int $userId, string $documentType, int $previous = 0): string
    {
        $type = match ($documentType) {
            'quote' => 'DEV',
            'invoice' => 'FAC',
            // Les avoirs ont leur propre suite continue, distincte de celle des factures.
            'credit_note' => 'AV',
            default => throw new \InvalidArgumentException('Type de document commercial inconnu.'),
        };
        $year = (int) now()->format('Y');

        $number = DB::transaction(function () use ($userId, $documentType, $year, $previous): int {
            self::initialize($userId, $documentType, $year, $previous);

            $sequence = DB::table('pro_document_sequences')
                ->where('user_id', $userId)
                ->where('document_type', $documentType)
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            $next = ((int) $sequence->last_number) + 1;

            DB::table('pro_document_sequences')
                ->where('id', $sequence->id)
                ->update(['last_number' => $next, 'updated_at' => now()]);

            return $next;
        }, 3);

        return sprintf('%s-%d-%06d-%04d', $type, $year, $userId, $number);
    }
}
