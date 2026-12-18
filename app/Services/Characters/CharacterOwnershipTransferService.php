<?php

namespace App\Services\Characters;

use App\DTOs\QuotaCheck;
use App\Models\Character;
use App\Models\CharacterTransfer;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifications\AccountCharacterNotificationService;
use App\Services\Quotas\QuotaService;
use App\Support\Audit\AuditScope;
use App\Support\Audit\AuditSeverity;
use App\Support\Quotas\QuotaKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CharacterOwnershipTransferService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AccountCharacterNotificationService $notifications,
        private readonly CharacterTransferCompletionService $completion,
        private readonly QuotaService $quotas,
    ) {}

    /** Caller must hold the character and receiving account locks and have verified fresh ownership proof. */
    public function transfer(Character $character, User $recipient, string $method): Character
    {
        if ($character->isClaimed()) {
            throw ValidationException::withMessages(['claim' => 'already_claimed']);
        }
        $previousOwner = User::query()->lockForUpdate()->findOrFail($character->user_id);
        $this->move($character, $previousOwner, $recipient, $method, $recipient);
        $this->notifications->notifyCharacterUnclaimed($character, $previousOwner, $recipient);

        return $character->fresh();
    }

    public function transferAsAdmin(Character $character, ?int $expectedOwnerId, int $recipientId, User $admin): Character
    {
        abort_unless($admin->is_admin, 403);

        return DB::transaction(function () use ($character, $expectedOwnerId, $recipientId, $admin) {
            $users = User::query()->whereKey(array_filter([$expectedOwnerId, $recipientId]))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $character = Character::query()->lockForUpdate()->findOrFail($character->id);
            if ($character->user_id !== $expectedOwnerId) {
                throw ValidationException::withMessages(['transfer' => 'ownership_changed']);
            }
            $recipient = $users->get($recipientId);
            if (! $recipient || $recipient->banned_at || $recipientId === $expectedOwnerId) {
                throw ValidationException::withMessages(['transfer' => 'invalid_recipient']);
            }
            $this->quotas->assert(new QuotaCheck(QuotaKey::CHARACTERS_TOTAL, $recipient));

            $previousOwner = $users->get($expectedOwnerId);
            // Settle the current owner's outstanding run choices before taking the next snapshot.
            if ($previousOwner && ($pending = $this->completion->pending($character, $previousOwner))) {
                $this->completion->complete($pending, $previousOwner, 'keep', 'keep', $admin);
            }
            $transfer = $this->move($character, $previousOwner, $recipient, 'admin', $admin);
            $this->completion->complete($transfer, $recipient, 'keep', 'keep', $admin);
            if ($previousOwner) {
                $this->notifications->notifyCharacterUnclaimed($character, $previousOwner, $admin);
            }
            $character = $character->fresh();
            $this->notifications->notifyCharacterAdded($character, 'admin', $admin);

            return $character;
        }, 3);
    }

    private function move(Character $character, ?User $previousOwner, User $recipient, string $method, User $actor): CharacterTransfer
    {
        $wasPrimary = (bool) $character->is_primary;
        $previousStatus = $character->isVerified() ? 'verified' : 'unverified';
        $transfer = $this->completion->begin($character, $recipient, $method);
        $character->fill([
            'user_id' => $recipient->id,
            'is_primary' => ($method !== 'admin' || $character->isVerified())
                && ! $recipient->primaryCharacter()->exists(),
            'verified_at' => $method === 'admin' ? $character->verified_at : now(),
            'claimed_at' => $method === 'admin' ? $character->claimed_at : now(),
            'add_method' => $method === 'xivauth' ? 'xivauth' : 'manual',
            'token' => null,
            'expires_at' => null,
        ])->save();

        if ($previousOwner && $wasPrimary && ! $previousOwner->characters()->where('is_primary', true)->exists()) {
            $replacement = $previousOwner->characters()->orderByDesc('verified_at')->orderBy('id')->lockForUpdate()->first();
            $replacement?->update(['is_primary' => true]);
        }

        $this->audit->log(
            action: 'character.transferred', severity: AuditSeverity::SEVERE_CHANGE,
            scopeType: AuditScope::CHARACTER, scopeId: $character->id,
            message: 'audit_log.events.character.transferred', actor: $actor, subject: $character,
            metadata: [
                'character_name' => $character->name, 'lodestone_id' => $character->lodestone_id,
                'verification_method' => $method, 'previous_status' => $previousStatus,
                'from_user_id' => $previousOwner?->id, 'from_user_name' => $previousOwner?->name,
                'to_user_id' => $recipient->id, 'to_user_name' => $recipient->name,
            ],
        );

        return $transfer;
    }
}
