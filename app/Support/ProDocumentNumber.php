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
            DB::table('pro_document_sequences')->insertOrIgnore([
                'user_id' => $userId,
                'document_type' => $documentType,
                'year' => $year,
                // Only the winning insert may initialise the sequence.
                'last_number' => $previous,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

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
