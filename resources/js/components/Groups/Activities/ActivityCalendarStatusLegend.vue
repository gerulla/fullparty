<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ActivityStatus, CalendarRunBadge } from '@/Types/ActivityCore';
import { BOOKMARKED_RUN_META, FOLLOWING_RUN_META, calendarStatusColor, getActivityStatusMeta, participationBadge } from '@/utils/activityStatusMeta';

const { t } = useI18n();
const props = defineProps<{ dots?: boolean; personalBadges?: CalendarRunBadge[]; visibleStatuses?: string[] }>();
const activityStatuses: ActivityStatus[] = ['draft', 'scheduled', 'upcoming', 'assigned', 'ongoing', 'complete', 'cancelled'];
const primaryBadges = (['pending', 'assigned', 'on_bench'] as const).map(participationBadge);
const items = computed(() => {
    if (props.personalBadges) {
        const badges = [...primaryBadges, FOLLOWING_RUN_META, BOOKMARKED_RUN_META, ...props.personalBadges];
        return [...new Map(badges.map(badge => [badge.labelKey, badge])).values()];
    }
    const statuses = activityStatuses.filter(status => !props.visibleStatuses || props.visibleStatuses.includes(status));
    const badges = statuses.map(status => ({
        ...getActivityStatusMeta(status), labelKey: `groups.activities.statuses.${status}`,
    }));
    return props.visibleStatuses ? badges : [...badges, ...primaryBadges];
});
</script>

<template>
    <div class="flex flex-wrap items-center gap-x-5 gap-y-3 border-t border-default/70 pt-4 pb-2 text-xs" :aria-label="t('groups.activities.legend.title')">
        <span class="font-medium text-toned">{{ t('groups.activities.legend.title') }}</span>
        <span v-for="item in items" :key="item.labelKey" class="inline-flex items-center gap-1.5 text-muted">
            <span v-if="dots" class="size-2 shrink-0 rounded-full" aria-hidden="true"
                :style="{ backgroundColor: calendarStatusColor(item.color) }" />
            <UIcon v-else :name="item.icon" class="size-4 shrink-0" :style="{ color: item.color === 'neutral' ? 'var(--ui-text)' : `var(--ui-${item.color})` }" />
            {{ t(item.labelKey) }}
        </span>
    </div>
</template>
