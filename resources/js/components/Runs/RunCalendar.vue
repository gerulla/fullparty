<script setup lang="ts">
import { computed, unref } from 'vue';
import { usePage, useRemember } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import ActivityMonthCalendar from '@/components/Groups/Activities/ActivityMonthCalendar.vue';
import type { ActivityIndexItem, GroupQuickCreateShortcut } from '@/Types/ActivityCore';
import { localizedValue } from '@/utils/localizedValue';

const props = defineProps<{
    group?: {
        slug: string
        permissions: { can_manage_activities: boolean }
    }
    activities: ActivityIndexItem[]
    initialDate?: string
    fourWeeks?: boolean
    quickCreateShortcuts?: GroupQuickCreateShortcut[]
}>();
const emit = defineEmits<{ rangeChange: [start: string]; bookmarkChanged: [] }>();

const { t, locale } = useI18n();
const page = usePage();
const filters = unref(useRemember({ search: '', selectedDateKey: null as string | null }, props.group ? `group-calendar.${props.group.slug}.filters` : 'my-calendar.four-week-filters'));
const fallbackLocale = computed(() => String(page.props.locale?.fallback ?? 'en'));
const filteredActivities = computed(() => {
    const query = filters.search.trim().toLocaleLowerCase(locale.value);
    if (!query) return props.activities;

    return props.activities.filter((activity) => [
        activity.title,
        props.group ? undefined : activity.group?.name,
        localizedValue(activity.activity_type?.draft_name, locale.value, fallbackLocale.value),
        activity.activity_type?.slug,
    ].some((value) => value?.toLocaleLowerCase(locale.value).includes(query)));
});

const searchUi = {
    base: 'rounded-lg bg-elevation-1 text-default placeholder:text-muted ring-elevation-4 shadow-sm hover:ring-elevation-5 focus-visible:ring-2 focus-visible:ring-brand-700 dark:bg-elevation-3 dark:ring-elevation-7 dark:shadow-none dark:hover:ring-elevation-9 dark:focus-visible:ring-brand-400',
    leadingIcon: 'text-muted',
};
</script>

<template>
    <ActivityMonthCalendar
        class="w-full"
        :group-slug="group?.slug"
        :activities="filteredActivities"
        :initial-date="initialDate"
        :four-weeks="fourWeeks"
        :selected-date-key="filters.selectedDateKey"
        :can-manage-activities="group?.permissions.can_manage_activities"
        :quick-create-shortcuts="quickCreateShortcuts ?? []"
        @range-change="emit('rangeChange', $event)"
        @bookmark-changed="emit('bookmarkChanged')"
        @update-selected-date-key="filters.selectedDateKey = $event"
    >
        <template v-if="$slots.notice" #notice><slot name="notice" /></template>
        <template #header-actions>
            <div class="flex min-w-0 items-center gap-0.5 sm:flex-1 sm:gap-2">
                <UInput
                    v-model="filters.search"
                    icon="i-lucide-search"
                    :placeholder="t('groups.activities.calendar.search_placeholder')"
                    :aria-label="t('groups.activities.calendar.search_placeholder')"
                    class="hidden min-w-0 max-w-72 flex-1 sm:inline-flex"
                    :ui="searchUi"
                />
                <UPopover class="sm:hidden">
                    <UButton
                        icon="i-lucide-search"
                        :color="filters.search ? 'brand' : 'neutral'"
                        variant="ghost"
                        class="size-10 shrink-0 justify-center rounded-lg p-0"
                        :aria-label="t('groups.activities.calendar.search_placeholder')"
                    />
                    <template #content>
                        <div class="p-3">
                            <UInput
                                v-model="filters.search"
                                autofocus
                                icon="i-lucide-search"
                                :placeholder="t('groups.activities.calendar.search_placeholder')"
                                :aria-label="t('groups.activities.calendar.search_placeholder')"
                                class="w-64 max-w-[calc(100vw-4rem)]"
                                :ui="searchUi"
                            />
                        </div>
                    </template>
                </UPopover>
                <slot name="search-actions" />
            </div>
        </template>
    </ActivityMonthCalendar>
</template>
