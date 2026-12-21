<?php

namespace App\Services;

use App\Models\ProClient;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DocumentClient
{
    /** Le nom seul ne suffit pas pour fusionner deux homonymes. */
    public static function resolve(User $owner, array $data): ProClient
    {
        if (! empty($data['client_id'])) {
            return $owner->proClients()->findOrFail($data['client_id']);
        }

        return DB::transaction(function () use ($owner, $data) {
            User::whereKey($owner->id)->lockForUpdate()->firstOrFail(['id']);
            $name = trim($data['client_name']);
            $email = trim($data['client_email'] ?? '');
            $address = trim($data['client_address'] ?? '');
            $phone = trim($data['client_phone'] ?? '');
            $matches = $owner->proClients()->where('name', $name)->where('status', '!=', 'archived');
            if ($email !== '' || $address !== '' || $phone !== '') {
                if ($email !== '') {
                    $matches->whereRaw('LOWER(email) = ?', [mb_strtolower($email)]);
                } elseif ($address !== '') {
                    $matches->where('address', $address);
                } else {
                    $matches->where('phone', $phone);
                }
                $clients = $matches->limit(2)->get();
                if ($clients->count() === 1) {
                    return $clients->first();
                }
            }

            return $owner->proClients()->create([
                'name' => $name, 'email' => $email ?: null, 'address' => $address ?: null,
                'phone' => $phone ?: null, 'company' => $data['client_company'] ?? null,
                'status' => 'active', 'source' => 'commercial_document', 'last_interaction_at' => now(),
            ]);
        }, 3);
    }
}
