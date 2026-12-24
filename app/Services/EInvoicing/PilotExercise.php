<?php

namespace App\Services\EInvoicing;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Only fictional choices and numbers. No relationship to the invoice or evidence tables. */
final class PilotExercise
{
    private const SELLER = [
        'save' => ['new' => 'draft', 'editing' => 'draft', 'correcting' => 'draft'],
        'edit' => ['draft' => 'editing', 'packed' => 'editing', 'missing' => 'editing', 'routed' => 'editing', 'rejected' => 'editing'],
        'pack' => ['draft' => 'packed'], 'missing' => ['packed' => 'missing'],
        'route' => ['packed' => 'routed', 'missing' => 'routed'],
        'send' => ['routed' => 'sent'], 'timeout' => ['routed' => 'uncertain'],
        'reconcile' => ['uncertain' => 'sent'], 'reject' => ['routed' => 'rejected'],
        'correct' => ['refused' => 'correcting'], 'credit' => ['accepted' => 'credited'],
        'confirm' => ['transferred' => 'paid'], 'report' => ['paid' => 'reported'],
    ];

    private const BUYER = [
        'receive' => ['sent' => 'received'], 'accept' => ['received' => 'accepted'],
        'refuse' => ['received' => 'refused'], 'half' => ['accepted' => 'partial'],
        'pay' => ['accepted' => 'transferred', 'partial' => 'transferred'],
    ];

    public static function advance(User $member, array $data): int
    {
        return DB::transaction(function () use ($member, $data) {
            $user = User::lockForUpdate()->findOrFail($member->id);
            $trial = DB::table('einvoice_trials')->where('user_id', $user->id)->lockForUpdate()->first();
            abort_unless($trial, 404);
            abort_unless(PilotTrial::state($trial, $user) === 'active', 403);
            abort_unless($trial->sequence == $data['sequence'] && $trial->revision === $data['revision'], 409);
            $history = json_decode($trial->exercise ?? '[]', true);
            $role = 'seller';
            $total = 0;
            foreach ($history as [$event, $value]) {
                if ($event === 'switch') {
                    $role = $value;
                } elseif ($event === 'save') {
                    $total = (int) round((float) str_replace(',', '.', $value['price']) * 100) * $value['quantity'];
                }
            }
            $action = $data['action'];
            $input = null;
            if ($action === 'reset') {
                $history = [];
                $stage = 'new';
            } else {
                abort_if(count($history) >= 200, 413);
                if ($action === 'switch') {
                    $input = $data['role'];
                    $stage = $trial->stage;
                } else {
                    $steps = $role === 'seller' ? self::SELLER : self::BUYER;
                    $stage = $steps[$action][$trial->stage] ?? null;
                    abort_unless($stage && ($action !== 'half' || $total >= 2), 422);
                    if ($action === 'save') {
                        $input = ['service' => $data['service'], 'quantity' => (int) $data['quantity'], 'price' => (string) $data['price']];
                    } elseif ($action === 'refuse') {
                        $input = $data['reason'];
                    }
                }
                $history[] = [$action, $input];
            }
            DB::table('einvoice_trials')->where('id', $trial->id)->update([
                'sequence' => $trial->sequence + 1, 'exercise' => json_encode($history, JSON_THROW_ON_ERROR),
                'stage' => $stage, 'played_at' => now(),
                'completed' => $trial->completed + (int) in_array($action, ['confirm', 'credit'], true),
                'incidents' => $trial->incidents + (int) in_array($action, ['timeout', 'reject', 'missing', 'refuse'], true),
            ]);

            return $trial->sequence + 1;
        });
    }
}
