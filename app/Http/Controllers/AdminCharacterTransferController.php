<?php

namespace App\Http\Controllers;

use App\Models\Character;
use App\Models\User;
use App\Services\Characters\CharacterOwnershipTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AdminCharacterTransferController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/CharacterTransfer');
    }

    public function characters(Request $request): JsonResponse
    {
        $search = $request->validate(['q' => ['required', 'string', 'max:255']])['q'];
        $matches = Character::query()
            ->select(['id', 'name', 'world', 'datacenter', 'lodestone_id', 'avatar_url', 'user_id'])
            ->with('user:id,name,email,avatar_url')
            ->when(ctype_digit($search),
                fn ($query) => $query->where('lodestone_id', $search),
                fn ($query) => $query->whereLike('name', "%{$search}%"))
            ->orderBy('name')->orderBy('world')->orderBy('id')->limit(25)->get();

        return response()->json(['data' => $matches]);
    }

    public function users(Request $request): JsonResponse
    {
        $search = $request->validate(['q' => ['required', 'string', 'max:255']])['q'];
        $matches = User::query()->select(['id', 'name', 'email', 'avatar_url'])
            ->whereNull('banned_at')
            ->where(fn ($query) => $query->whereLike('name', "%{$search}%")->orWhereLike('email', "%{$search}%")
                ->when(ctype_digit($search), fn ($query) => $query->orWhere('id', (int) $search)))
            ->orderByRaw('case when id = ? then 0 else 1 end', [ctype_digit($search) ? (int) $search : 0])
            ->orderBy('name')->orderBy('id')->limit(25)->get();

        return response()->json(['data' => $matches]);
    }

    public function store(Request $request, Character $character, CharacterOwnershipTransferService $transfers): JsonResponse
    {
        $data = $request->validate([
            'expected_owner_id' => ['present', 'nullable', 'integer', 'min:1'],
            'recipient_id' => ['required', 'integer', 'min:1'],
        ]);
        $character = $transfers->transferAsAdmin(
            $character,
            isset($data['expected_owner_id']) ? (int) $data['expected_owner_id'] : null,
            (int) $data['recipient_id'],
            $request->user(),
        );

        return response()->json(['user' => $character->user()->firstOrFail(['id', 'name', 'email', 'avatar_url'])]);
    }
}
