<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivitySlot;
use App\Models\Character;
use App\Models\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GroupActivityManualSlotAssignmentOptionsController extends Controller
{
    public function show(
        Request $request,
        Group $group,
        Activity $activity,
        ActivitySlot $slot,
    ): JsonResponse {
        $this->authorize('manageDashboard', [$activity, $group]);

        if ($activity->isArchived()) {
            abort(403);
        }

        if ((int) $slot->activity_id !== (int) $activity->id) {
            abort(404);
        }

        $validated = $request->validate([
            'source_slot_id' => ['sometimes', 'nullable', 'integer'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $search = trim($validated['search'] ?? '');
        $source = isset($validated['source_slot_id'])
            ? $activity->slots()->findOrFail($validated['source_slot_id'], ['id', 'assigned_character_id'])
            : $slot;

        $searching = $source->assigned_character_id === null && mb_strlen($search) >= 2;

        if ($source->assigned_character_id !== null) {
            // Edits and moves can only use the character already in the source slot.
            $query = $group->verifiedMemberCharacters()->whereKey($source->assigned_character_id);
        } elseif ($searching) {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query = $group->verifiedMemberCharacters()
                ->where(fn ($match) => $match
                    ->whereRaw("lower(name) like lower(?) escape '!'", [$pattern])
                    ->orWhereRaw("lower(world) like lower(?) escape '!'", [$pattern])
                    ->orWhereHas('user', fn ($user) => $user->whereRaw("lower(name) like lower(?) escape '!'", [$pattern])));
        } else {
            $query = $request->user()->characters();
        }

        $reserved = $activity->slots()->reorder()
            ->whereNotNull('assigned_character_id')
            ->whereKeyNot($source->id)
            ->select('assigned_character_id');

        $query->select(['id', 'user_id', 'name', 'avatar_url', 'world', 'datacenter'])
            ->with('user:id,name')
            ->whereNotIn('id', $reserved)
            ->orderByDesc('is_primary')
            ->orderBy('name')
            ->orderBy('id');

        $page = $searching ? $query->simplePaginate(30, page: $validated['page'] ?? 1) : null;
        $characters = $page?->getCollection() ?? $query->get();

        return response()->json([
            'characters' => $characters->map(fn (Character $character) => [
                'id' => $character->id,
                'name' => $character->name,
                'avatar_url' => $character->avatar_url,
                'world' => $character->world,
                'datacenter' => $character->datacenter,
                'user_name' => $character->user?->name,
            ]),
            'has_more' => $page?->hasMorePages() ?? false,
        ]);
    }
}
