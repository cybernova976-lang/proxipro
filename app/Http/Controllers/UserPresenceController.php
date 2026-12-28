<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Services\UserPresence;
use App\Support\MemberPage;
use App\Support\MemberPageShare;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserPresenceController extends Controller
{
    public function assistance(Request $request)
    {
        abort_unless($request->user()->is_active && ! $request->user()->isAdmin(), 403);
        $data = $request->validate(['action' => 'required|in:start,stop']);
        MemberPageShare::stop($request);
        $id = $data['action'] === 'start' ? MemberPageShare::start($request) : null;

        return response()->json(['id' => $id])->header('Cache-Control', 'private, no-store');
    }

    public function __invoke(Request $request, UserPresence $presence)
    {
        $data = $request->validate([
            'tab_id' => 'required|uuid',
            'sequence' => 'required|integer|min:1|max:2147483647',
            'active' => 'required|boolean',
            'page' => ['nullable', 'string', Rule::in(array_keys(MemberPage::labels()))],
            'page_state' => ['nullable', 'string', Rule::in(array_keys(MemberPage::STATES))],
            'assistance' => 'nullable|uuid',
            'shared_section' => ['nullable', 'string', Rule::in(array_keys(MemberPage::labels()))],
            'focused' => 'sometimes|boolean',
            'conversation_ids' => 'sometimes|array|max:30',
            'conversation_ids.*' => 'integer|min:1|distinct',
        ]);
        $user = $request->user();
        abort_unless($user->is_active, 403);
        // Automatic reporting always respects browser and device choices.
        $state = MemberPage::exclusion($request) ?? $data['page_state'] ?? null;
        $page = $state ? null : ($data['page'] ?? null);
        if ($page === null && $state === null) {
            $state = array_key_exists('page', $data) ? 'unavailable' : 'legacy';
        }
        $until = null;
        if ($request->boolean('active') && isset($data['assistance'], $data['shared_section'])) {
            $share = MemberPageShare::current($request);
            if ($share && hash_equals($share['id'], $data['assistance'])) {
                $page = $data['shared_section'];
                $state = null;
                $until = $share['until'];
            }
        }
        $presence->heartbeat($user, $request->session()->getId(), $data['tab_id'],
            (int) $data['sequence'], $request->boolean('active'), $page, $request->boolean('focused'), $state, $until);
        // La présence n'est consultable que pour ses propres conversations.
        $conversations = Conversation::withoutEagerLoads()->forParticipant($user->id)
            ->whereIn('id', $data['conversation_ids'] ?? [])->get();

        return response()->json([
            'sharing' => $until !== null,
            'presences' => (object) $presence->forConversations($conversations, $user->id),
        ])->header('Cache-Control', 'private, no-store');
    }
}
