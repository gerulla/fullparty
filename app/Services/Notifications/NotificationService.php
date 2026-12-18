<?php

namespace App\Services\Notifications;

use App\Models\NotificationDelivery;
use App\Models\NotificationEvent;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\Notifications\NotificationCategory;
use App\Support\Notifications\NotificationChannel;
use App\Support\Notifications\NotificationPreferenceChannel;
use App\Support\Notifications\NotificationTopic;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class NotificationService
{
    public function __construct(
        private readonly NotificationDeliveryDispatcher $deliveryDispatcher,
        private readonly NotificationRealtimeService $notificationRealtimeService,
        private readonly NotificationPreferenceResolver $preferenceResolver,
        private readonly WebPushDispatcher $webPush,
    ) {}

    public function createEvent(
        string $type,
        string $category,
        string $titleKey,
        ?string $bodyKey = null,
        array $messageParams = [],
        ?string $actionUrl = null,
        User|int|null $actor = null,
        Model|array|null $subject = null,
        ?array $payload = null,
        bool $isMandatory = false,
        ?string $topic = null,
        ?int $groupId = null,
    ): NotificationEvent {
        NotificationCategory::ensureValid($category);
        $topic ??= NotificationTopic::forType($type, $category);
        NotificationTopic::ensureValid($topic);

        $subjectPayload = $this->resolveSubject($subject);

        return NotificationEvent::query()->forceCreate([
            'type' => $type,
            'category' => $category,
            'topic' => $topic,
            'is_mandatory' => $isMandatory,
            'group_id' => $groupId,
            'actor_user_id' => $this->resolveActorId($actor),
            'subject_type' => $subjectPayload['subject_type'],
            'subject_id' => $subjectPayload['subject_id'],
            'title_key' => $titleKey,
            'body_key' => $bodyKey,
            'message_params' => $messageParams === [] ? null : $messageParams,
            'action_url' => filled($actionUrl) ? $actionUrl : null,
            'payload' => $payload === [] ? null : $payload,
        ]);
    }

    /**
     * @param  User|iterable<int, User>  $recipients
     * @return Collection<int, UserNotification>
     */
    public function sendInAppNotifications(NotificationEvent $event, User|iterable $recipients): Collection
    {
        $normalizedRecipients = $this->normalizeRecipients($recipients);

        return $normalizedRecipients
            ->filter(fn (User $recipient) => $this->recipientWantsEvent($recipient, $event, NotificationPreferenceChannel::IN_APP))
            ->map(function (User $recipient) use ($event) {
                $notification = UserNotification::query()->firstOrCreate([
                    'notification_event_id' => $event->id,
                    'user_id' => $recipient->id,
                ]);

                if ($notification->wasRecentlyCreated) {
                    $this->webPush->inbox($notification);
                    $this->broadcastInboxUpdated($recipient);
                }

                return $notification;
            })
            ->values();
    }

    /**
     * @param  User|iterable<int, User>  $recipients
     * @return Collection<int, UserNotification>
     */
    public function sendAggregatedInAppNotifications(
        NotificationEvent $event,
        User|iterable $recipients,
        string $aggregateKey,
        int $incrementBy = 1,
    ): Collection {
        if ($incrementBy < 1) {
            throw new InvalidArgumentException('Aggregate notifications must increment by at least one item.');
        }

        $normalizedRecipients = $this->normalizeRecipients($recipients);

        return $normalizedRecipients
            ->filter(fn (User $recipient) => $this->recipientWantsEvent($recipient, $event, NotificationPreferenceChannel::IN_APP))
            ->map(function (User $recipient) use ($event, $aggregateKey, $incrementBy) {
                $existingNotification = UserNotification::query()
                    ->where('user_id', $recipient->id)
                    ->where('aggregate_key', $aggregateKey)
                    ->whereNull('read_at')
                    ->latest('created_at')
                    ->first();

                if (! $existingNotification) {
                    $this->syncAggregateCountOnEvent($event, $incrementBy);

                    $notification = UserNotification::query()->forceCreate([
                        'notification_event_id' => $event->id,
                        'user_id' => $recipient->id,
                        'aggregate_key' => $aggregateKey,
                        'aggregate_count' => $incrementBy,
                    ]);

                    $this->webPush->inbox($notification);
                    $this->broadcastInboxUpdated($recipient);

                    return $notification;
                }

                $newCount = (int) $existingNotification->aggregate_count + $incrementBy;

                $this->syncAggregateCountOnEvent($event, $newCount);

                $existingNotification->forceFill([
                    'notification_event_id' => $event->id,
                    'aggregate_count' => $newCount,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->save();

                $this->webPush->inbox($existingNotification);
                $this->broadcastInboxUpdated($recipient);

                return $existingNotification->fresh();
            })
            ->values();
    }

    /**
     * @param  User|iterable<int, User>  $recipients
     * @param  array<int, string>|null  $channels
     * @return Collection<int, NotificationDelivery>
     */
    public function sendOffSiteNotifications(
        NotificationEvent $event,
        User|iterable $recipients,
        ?array $channels = null,
    ): Collection {
        $normalizedRecipients = $this->normalizeRecipients($recipients);
        $normalizedRecipients->loadMissing('discordUserIntegration');

        $resolvedChannels = $this->normalizeChannels($channels);
        $deliveries = collect();
        $timestamp = now();

        foreach ($normalizedRecipients as $recipient) {
            foreach ($resolvedChannels as $channel) {
                $outcome = $this->resolveDeliveryOutcome($event, $recipient, $channel);

                $delivery = NotificationDelivery::query()->firstOrNew([
                    'notification_event_id' => $event->id,
                    'user_id' => $recipient->id,
                    'channel' => $channel,
                ]);

                if (
                    $delivery->exists
                    && in_array($delivery->status, [
                        NotificationDelivery::STATUS_PENDING,
                        NotificationDelivery::STATUS_SENT,
                    ], true)
                ) {
                    $deliveries->push($delivery);

                    continue;
                }

                $delivery->fill([
                    'status' => $outcome['status'],
                    'target' => $outcome['target'],
                    'queued_at' => $outcome['status'] === NotificationDelivery::STATUS_PENDING ? $timestamp : null,
                    'sent_at' => null,
                    'failed_at' => null,
                    'skipped_at' => $outcome['status'] === NotificationDelivery::STATUS_SKIPPED ? $timestamp : null,
                    'status_reason' => $outcome['reason'],
                    'response_payload' => null,
                ]);

                $delivery->save();

                if ($delivery->status === NotificationDelivery::STATUS_PENDING) {
                    $delivery->setRelation('notificationEvent', $event);
                    $delivery->setRelation('user', $recipient);
                    $this->deliveryDispatcher->dispatch($delivery);
                }

                $deliveries->push($delivery->fresh());
            }
        }

        return $deliveries;
    }

    /**
     * @return array{status: string, reason: ?string, target: ?string}
     */
    public function determineDeliveryOutcome(NotificationEvent $event, User $recipient, string $channel): array
    {
        NotificationChannel::ensureValid($channel);
        $recipient->loadMissing('discordUserIntegration');

        return $this->resolveDeliveryOutcome($event, $recipient, $channel);
    }

    /**
     * @return EloquentCollection<int, User>
     */
    public function eligibleBroadcastRecipients(
        NotificationEvent $event,
        int $minUserId,
        int $maxUserId,
    ): EloquentCollection {
        $query = User::query()
            ->with('discordUserIntegration')
            ->whereBetween('id', [$minUserId, $maxUserId])
            ->orderBy('id');

        if (! $event->is_mandatory) {
            $query->where(function ($query) use ($event): void {
                $query
                    ->where(NotificationCategory::preferenceField($event->category), true)
                    ->orWhereHas('notificationPreferences', function ($preferenceQuery) use ($event): void {
                        $preferenceQuery
                            ->where('topic', $this->preferenceResolver->eventTopic($event))
                            ->where('enabled', true)
                            ->whereIn('channel', NotificationPreferenceChannel::OFF_SITE_VALUES);
                    });
            });
        }

        return $query->get();
    }

    /**
     * @param  iterable<int, User>  $recipients
     * @return EloquentCollection<int, User>
     */
    public function normalizeRecipientsForBroadcast(iterable $recipients): EloquentCollection
    {
        return $this->normalizeRecipients($recipients);
    }

    /**
     * @param  array<int, string>|null  $channels
     * @return array<int, string>
     */
    private function normalizeChannels(?array $channels): array
    {
        $resolvedChannels = $channels ?? NotificationChannel::VALUES;

        foreach ($resolvedChannels as $channel) {
            NotificationChannel::ensureValid($channel);
        }

        return array_values(array_unique($resolvedChannels));
    }

    /**
     * @param  User|iterable<int, User>  $recipients
     * @return EloquentCollection<int, User>
     */
    private function normalizeRecipients(User|iterable $recipients): EloquentCollection
    {
        $items = $recipients instanceof User
            ? [$recipients]
            : collect($recipients)->all();

        foreach ($items as $recipient) {
            if (! $recipient instanceof User) {
                throw new InvalidArgumentException('Notification recipients must be persisted user models.');
            }

            if (! $recipient->exists) {
                throw new InvalidArgumentException('Notification recipients must be persisted user models.');
            }
        }

        return new EloquentCollection(
            collect($items)
                ->unique(fn (User $recipient) => $recipient->id)
                ->values()
                ->all()
        );
    }

    private function recipientWantsEvent(User $recipient, NotificationEvent $event, string $channel): bool
    {
        return $this->preferenceResolver->wants($recipient, $event, $channel);
    }

    /**
     * @return array{status: string, reason: ?string, target: ?string}
     */
    private function resolveDeliveryOutcome(NotificationEvent $event, User $recipient, string $channel): array
    {
        if (! $this->recipientWantsEvent($recipient, $event, $channel)) {
            return [
                'status' => NotificationDelivery::STATUS_SKIPPED,
                'reason' => $this->disabledPreferenceReason($event, $recipient, $channel),
                'target' => $this->resolveChannelTarget($recipient, $channel),
            ];
        }

        return match ($channel) {
            NotificationChannel::EMAIL => $this->resolveEmailDeliveryOutcome($recipient),
            NotificationChannel::DISCORD => $this->resolveDiscordDeliveryOutcome($recipient),
            default => throw new InvalidArgumentException("Invalid notification channel [{$channel}] supplied."),
        };
    }

    /**
     * @return array{status: string, reason: ?string, target: ?string}
     */
    private function resolveEmailDeliveryOutcome(User $recipient): array
    {
        if (! $recipient->email_notifications) {
            return [
                'status' => NotificationDelivery::STATUS_SKIPPED,
                'reason' => 'channel_preference_disabled',
                'target' => filled($recipient->email) ? $recipient->email : null,
            ];
        }

        if (! filled($recipient->email)) {
            return [
                'status' => NotificationDelivery::STATUS_SKIPPED,
                'reason' => 'missing_email_address',
                'target' => null,
            ];
        }

        return [
            'status' => NotificationDelivery::STATUS_PENDING,
            'reason' => null,
            'target' => $recipient->email,
        ];
    }

    /**
     * @return array{status: string, reason: ?string, target: ?string}
     */
    private function resolveDiscordDeliveryOutcome(User $recipient): array
    {
        $target = $this->resolveDiscordTarget($recipient);

        if (! $target) {
            return [
                'status' => NotificationDelivery::STATUS_SKIPPED,
                'reason' => 'missing_discord_account',
                'target' => null,
            ];
        }

        return [
            'status' => NotificationDelivery::STATUS_PENDING,
            'reason' => null,
            'target' => $target,
        ];
    }

    private function resolveChannelTarget(User $recipient, string $channel): ?string
    {
        return match ($channel) {
            NotificationChannel::EMAIL => filled($recipient->email) ? $recipient->email : null,
            NotificationChannel::DISCORD => $this->resolveDiscordTarget($recipient),
            default => null,
        };
    }

    private function disabledPreferenceReason(NotificationEvent $event, User $recipient, string $channel): string
    {
        $topic = $this->preferenceResolver->eventTopic($event);
        $hasExplicitPreference = $recipient->notificationPreferences()
            ->where('topic', $topic)
            ->where('channel', $channel)
            ->exists();

        if (
            ! $hasExplicitPreference
            && ! $recipient->{NotificationCategory::preferenceField($event->category)}
        ) {
            return 'category_preference_disabled';
        }

        if (
            ($channel === NotificationChannel::EMAIL && ! $recipient->email_notifications)
            || ($channel === NotificationChannel::DISCORD && ! $recipient->discord_notifications)
        ) {
            return 'channel_preference_disabled';
        }

        return 'notification_preference_disabled';
    }

    private function resolveDiscordTarget(User $recipient): ?string
    {
        return filled($recipient->discordUserIntegration?->discord_user_id)
            ? $recipient->discordUserIntegration->discord_user_id
            : null;
    }

    private function syncAggregateCountOnEvent(NotificationEvent $event, int $count): void
    {
        $messageParams = $event->message_params ?? [];
        $messageParams['count'] = $count;

        $event->forceFill([
            'message_params' => $messageParams,
        ])->save();
    }

    private function broadcastInboxUpdated(User $recipient): void
    {
        $this->notificationRealtimeService->broadcastUserInboxUpdated($recipient);
    }

    private function resolveActorId(User|int|null $actor): ?int
    {
        if ($actor instanceof User) {
            return $actor->id;
        }

        return $actor;
    }

    /**
     * @return array{subject_type: ?string, subject_id: ?int}
     */
    private function resolveSubject(Model|array|null $subject): array
    {
        if ($subject instanceof Model) {
            return [
                'subject_type' => $subject::class,
                'subject_id' => (int) $subject->getKey(),
            ];
        }

        if ($subject === null) {
            return [
                'subject_type' => null,
                'subject_id' => null,
            ];
        }

        if (
            array_key_exists('subject_type', $subject)
            && array_key_exists('subject_id', $subject)
        ) {
            return [
                'subject_type' => $subject['subject_type'],
                'subject_id' => $subject['subject_id'],
            ];
        }

        throw new InvalidArgumentException('Notification subject must be a model, null, or an array with subject_type and subject_id.');
    }
}
