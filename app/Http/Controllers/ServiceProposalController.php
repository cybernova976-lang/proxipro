<?php

namespace App\Http\Controllers;

use App\Http\Middleware\MemberProtection;
use App\Models\Ad;
use App\Models\ServiceOrder;
use App\Models\ServiceProposal;
use App\Notifications\ServiceProposalReceivedNotification;
use App\Notifications\ServiceProposalStatusNotification;
use App\Services\MemberSignals;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ServiceProposalController extends Controller
{
    public function index()
    {
        $user = Auth::user();

        $sentProposals = ServiceProposal::with(['ad.user', 'serviceOrder'])
            ->where('provider_id', $user->id)
            ->latest()
            ->paginate(12, ['*'], 'sent_page');

        $receivedProposals = ServiceProposal::with(['ad', 'provider', 'serviceOrder'])
            ->whereHas('ad', fn ($query) => $query->where('user_id', $user->id))
            ->latest()
            ->paginate(12, ['*'], 'received_page');

        return view('proposals.index', compact('sentProposals', 'receivedProposals'));
    }

    public function compare(Ad $ad)
    {
        abort_unless($ad->user_id === Auth::id(), 403);
        abort_unless($ad->service_type === 'demande', 404);

        $proposals = $ad->serviceProposals()
            ->whereIn('status', [ServiceProposal::STATUS_PENDING, ServiceProposal::STATUS_ACCEPTED])
            ->with([
                'serviceOrder',
                'provider' => fn ($query) => $query
                    ->with(['services' => fn ($services) => $services->where('is_active', true)->limit(2)])
                    ->withCount('verifiedReviewsReceived')
                    ->withAvg(
                        ['verifiedReviewsReceived as verified_reviews_avg' => fn ($reviews) => $reviews],
                        'rating'
                    ),
            ])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [ServiceProposal::STATUS_ACCEPTED])
            ->orderBy('amount')
            ->orderBy('scheduled_for')
            ->get();

        $pendingProposals = $proposals->where('status', ServiceProposal::STATUS_PENDING);
        $minimumAmount = $pendingProposals->min(fn (ServiceProposal $proposal) => (float) $proposal->amount);
        $earliestDate = $pendingProposals
            ->pluck('scheduled_for')
            ->filter()
            ->sort()
            ->first();

        return view('proposals.compare', compact(
            'ad',
            'proposals',
            'minimumAmount',
            'earliestDate'
        ));
    }

    public function store(Request $request, Ad $ad)
    {
        abort_if($ad->user?->isInvisibleAdmin(), 404);
        $provider = Auth::user();

        abort_unless(
            $ad->service_type === 'demande'
                && $ad->status === 'active'
                && (! $ad->expires_at || $ad->expires_at->isFuture()),
            422
        );
        abort_if($ad->user_id === $provider->id, 403);

        if (! $provider->isProfessionnel() && ! $provider->isServiceProvider()) {
            return back()->with('error', 'Activez votre profil prestataire avant d’envoyer une proposition.');
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:1|max:999999.99',
            'message' => 'required|string|min:20|max:1500',
            'scheduled_for' => 'nullable|date|after_or_equal:today',
        ]);

        $existing = ServiceProposal::where('ad_id', $ad->id)
            ->where('provider_id', $provider->id)
            ->first();

        if ($existing && $existing->status !== ServiceProposal::STATUS_PENDING) {
            return back()->with('error', 'Cette proposition a déjà été traitée et ne peut plus être modifiée.');
        }

        if (! $existing) {
            MemberProtection::admit($request, 'proposal');
        }

        $proposal = ServiceProposal::updateOrCreate(
            ['ad_id' => $ad->id, 'provider_id' => $provider->id],
            [
                'amount' => round((float) $validated['amount'], 2),
                'message' => $validated['message'],
                'scheduled_for' => $validated['scheduled_for'] ?? null,
                'status' => ServiceProposal::STATUS_PENDING,
            ]
        );

        if ($proposal->wasRecentlyCreated) {
            MemberSignals::activity($request, 'proposal');
        }
        $proposal->load(['ad', 'provider']);
        \App\Support\SafeNotifier::send($ad->user, new ServiceProposalReceivedNotification($proposal));

        return redirect()->route('proposals.index')
            ->with('success', 'Votre proposition chiffrée a bien été envoyée.');
    }

    public function accept(ServiceProposal $proposal)
    {
        $client = Auth::user();
        abort_unless($proposal->ad->user_id === $client->id, 403);

        $refusedProposals = collect();

        $accepted = DB::transaction(function () use ($proposal, $client, &$refusedProposals) {
            $proposal = ServiceProposal::with(['ad', 'provider'])
                ->lockForUpdate()
                ->findOrFail($proposal->id);

            abort_unless($proposal->status === ServiceProposal::STATUS_PENDING, 422);

            $split = \App\Support\MarketplaceCommission::split((float) $proposal->amount);

            $order = ServiceOrder::create([
                'order_number' => 'CMD-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'ad_id' => $proposal->ad_id,
                'buyer_id' => $client->id,
                'seller_id' => $proposal->provider_id,
                'amount' => $split['amount'],
                'commission_amount' => $split['commission_amount'],
                'seller_amount' => $split['seller_amount'],
                'status' => ServiceOrder::STATUS_AWAITING_PAYMENT,
                'payment_status' => ServiceOrder::PAYMENT_AWAITING,
                'message' => $proposal->message,
                'scheduled_for' => $proposal->scheduled_for,
                'accepted_at' => now(),
                'metadata' => [
                    'source' => 'service_proposal',
                    'service_proposal_id' => $proposal->id,
                    'ad_title' => $proposal->ad->title,
                ],
            ]);

            $proposal->update([
                'status' => ServiceProposal::STATUS_ACCEPTED,
                'service_order_id' => $order->id,
                'responded_at' => now(),
            ]);

            $refusedProposals = ServiceProposal::with(['ad', 'provider'])
                ->where('ad_id', $proposal->ad_id)
                ->whereKeyNot($proposal->id)
                ->where('status', ServiceProposal::STATUS_PENDING)
                ->get();

            ServiceProposal::whereIn('id', $refusedProposals->pluck('id'))->update([
                'status' => ServiceProposal::STATUS_REFUSED,
                'responded_at' => now(),
            ]);

            return $proposal->fresh(['ad', 'provider', 'serviceOrder']);
        });

        \App\Support\SafeNotifier::send($accepted->provider, new ServiceProposalStatusNotification($accepted));
        $refusedProposals->each(function (ServiceProposal $refused) {
            $refused->status = ServiceProposal::STATUS_REFUSED;
            \App\Support\SafeNotifier::send($refused->provider, new ServiceProposalStatusNotification($refused));
        });

        return redirect()->route('service-orders.index')
            ->with('success', 'Proposition choisie. Votre commande est créée : vous pouvez payer en ligne.');
    }

    public function refuse(ServiceProposal $proposal)
    {
        abort_unless($proposal->ad->user_id === Auth::id(), 403);
        abort_unless($proposal->status === ServiceProposal::STATUS_PENDING, 422);

        $proposal->update([
            'status' => ServiceProposal::STATUS_REFUSED,
            'responded_at' => now(),
        ]);

        $proposal->load(['ad', 'provider']);
        \App\Support\SafeNotifier::send($proposal->provider, new ServiceProposalStatusNotification($proposal));

        return back()->with('success', 'La proposition a été refusée.');
    }

    public function withdraw(ServiceProposal $proposal)
    {
        abort_unless($proposal->provider_id === Auth::id(), 403);
        abort_unless($proposal->status === ServiceProposal::STATUS_PENDING, 422);

        $proposal->update([
            'status' => ServiceProposal::STATUS_WITHDRAWN,
            'responded_at' => now(),
        ]);

        return back()->with('success', 'Votre proposition a été retirée.');
    }
}
