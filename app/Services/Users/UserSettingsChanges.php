<?php

namespace App\Services\Users;

use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifications\NotificationService;
use App\Support\Audit\AuditScope;
use App\Support\Audit\AuditSeverity;
use App\Support\Notifications\NotificationCategory;
use App\Support\Notifications\NotificationTopic;

final class UserSettingsChanges
{
    private const NOTIFICATION_SETTING_LABEL_KEYS = [
        'application_notifications' => 'settings.notifications.applications',
        'run_and_reminder_notifications' => 'settings.notifications.runs_and_reminders',
        'group_update_notifications' => 'settings.notifications.group_updates',
        'assignment_notifications' => 'settings.notifications.assignments',
        'account_character_notifications' => 'settings.notifications.account_character_updates',
        'system_notice_notifications' => 'settings.notifications.system_notices',
    ];

    private const NOTIFICATION_CHANNEL_LABEL_KEYS = [
        'email_notifications' => 'settings.notifications.email_notifications',
        'discord_notifications' => 'settings.notifications.discord_notifications',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly NotificationService $notificationService,
    ) {}

    public function identity(User $user, string $type, string $field, ?string $previous, ?string $value, string $label): void
    {
        if ($previous === $value) {
            return;
        }
        $changes = [$field => ['old' => $previous, 'new' => $value]];
        $this->logUserSettingsChange($user, $type, 'audit_log.events.'.$type, $changes);
        $this->notify($user, $type, 'notifications.'.$type.'.title', 'notifications.'.$type.'.body', $changes, [$field => $label]);
    }

    public function logUserSettingsChange(
        User $user,
        string $action,
        string $message,
        array $changes,
    ): void {
        if ($changes === []) {
            return;
        }

        $this->auditLogger->log(
            action: $action,
            severity: AuditSeverity::INFO,
            scopeType: AuditScope::USER,
            scopeId: $user->id,
            message: $message,
            actor: $user,
            subject: $user,
            metadata: [
                'changed_fields' => array_keys($changes),
                'changes' => $changes,
            ],
        );
    }

    public function notifications(User $user, array $changes): void
    {
        if ($changes === []) {
            return;
        }

        $this->logUserSettingsChange($user, 'user.settings.notifications_updated', 'audit_log.events.user.settings.notifications_updated', $changes);
        $changedCategoryLabelKeys = [];
        $changedChannelLabelKeys = [];

        foreach (array_keys($changes) as $field) {
            if (isset(self::NOTIFICATION_SETTING_LABEL_KEYS[$field])) {
                $changedCategoryLabelKeys[] = self::NOTIFICATION_SETTING_LABEL_KEYS[$field];
            }

            if (isset(self::NOTIFICATION_CHANNEL_LABEL_KEYS[$field])) {
                $changedChannelLabelKeys[] = self::NOTIFICATION_CHANNEL_LABEL_KEYS[$field];
            }
        }

        $changedSettingLabelKeys = array_values([
            ...$changedCategoryLabelKeys,
            ...$changedChannelLabelKeys,
        ]);

        $this->notify(
            user: $user,
            type: 'user.settings.notifications_updated',
            titleKey: 'notifications.user.settings.notifications_updated.title',
            bodyKey: 'notifications.user.settings.notifications_updated.body',
            changes: $changes,
            fieldLabelKeys: [
                ...self::NOTIFICATION_SETTING_LABEL_KEYS,
                ...self::NOTIFICATION_CHANNEL_LABEL_KEYS,
            ],
            extraMessageParams: [
                'changed_category_label_keys' => array_values($changedCategoryLabelKeys),
                'changed_channel_label_keys' => array_values($changedChannelLabelKeys),
            ],
            extraPayload: [
                'changed_category_label_keys' => array_values($changedCategoryLabelKeys),
                'changed_channel_label_keys' => array_values($changedChannelLabelKeys),
            ],
        );
    }

    /**
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     * @param  array<string, string>  $fieldLabelKeys
     * @param  array<string, mixed>  $extraMessageParams
     * @param  array<string, mixed>  $extraPayload
     */
    public function notify(
        User $user,
        string $type,
        string $titleKey,
        string $bodyKey,
        array $changes,
        array $fieldLabelKeys,
        array $extraMessageParams = [],
        array $extraPayload = [],
    ): void {
        if ($changes === []) {
            return;
        }

        $changedSettingLabelKeys = collect(array_keys($changes))
            ->map(fn (string $field) => $fieldLabelKeys[$field] ?? null)
            ->filter()
            ->values()
            ->all();

        $event = $this->notificationService->createEvent(
            type: $type,
            category: NotificationCategory::ACCOUNT_CHARACTER_UPDATES,
            titleKey: $titleKey,
            bodyKey: $bodyKey,
            messageParams: array_merge($extraMessageParams, [
                'changed_setting_label_keys' => $changedSettingLabelKeys,
            ]),
            actionUrl: route('settings'),
            actor: $user,
            subject: $user,
            payload: array_merge($extraPayload, [
                'changed_fields' => array_keys($changes),
                'changes' => $changes,
                'changed_setting_label_keys' => $changedSettingLabelKeys,
            ]),
            isMandatory: false,
            topic: NotificationTopic::ACCOUNT_SETTINGS,
        );

        $this->notificationService->sendInAppNotifications($event, $user);
    }
}
