<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { EventActivity, EventLeaderboard } from '@/Types/SiteEvent'
import { localizedValue } from '@/utils/localizedValue'

const props = defineProps<{ activities: EventActivity[]; stats: Record<string, string[]> }>()
const sets = defineModel<EventLeaderboard[]>({ required: true })
const { t, locale } = useI18n()
const stats = computed(() => Object.keys(props.stats).map(value => ({ value, label: t('site_events.stats.' + value) })))
const activities = computed(() => props.activities.map(type => ({
    value: String(type.id), label: localizedValue(type.name, locale.value),
})))
const anyActivity = computed(() => [{ value: 'all', label: t('site_events.all_activities') }, ...activities.value])

function milestones(id: number | null) {
    return props.activities.find(type => type.id === id)?.points.map(point => ({
        value: point.key, label: localizedValue(point.label, locale.value) || point.key,
    })) ?? []
}
function create(stat: string, key = ''): EventLeaderboard {
    return {
        key, stat, rank_by: props.stats[stat][0],
        activity_type_id: null, milestone_key: null, achievement_id: null,
    }
}
function update(index: number, patch: Partial<EventLeaderboard>) {
    sets.value = sets.value.map((row, i) => i === index ? { ...row, ...patch } : row)
}
</script>

<template>
    <section class="admin-panel space-y-4 p-4 sm:p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold">{{ t('site_events.leaderboards') }} ({{ sets.length }})</h2>
                <p class="mt-1 text-sm text-muted">{{ t('site_events.set_help') }}</p>
            </div>
            <UButton icon="i-lucide-plus" variant="outline" :label="t('site_events.add_set')" :disabled="sets.length >= 30"
                @click="sets = [...sets, create(stats[0].value)]" />
        </div>
        <div v-for="(set, index) in sets" :key="index" class="admin-inset grid gap-3 p-3 sm:grid-cols-2 lg:grid-cols-[repeat(4,minmax(0,1fr))_auto]">
            <UFormField :label="t('site_events.set_key')" required>
                <UInput :model-value="set.key" class="w-full" :maxlength="64" placeholder="blood-kills"
                    @update:model-value="update(index, { key: String($event) })" />
            </UFormField>
            <UFormField :label="t('site_events.stat')">
                <USelect :model-value="set.stat" :items="stats" class="w-full"
                    @update:model-value="update(index, create($event, set.key))" />
            </UFormField>
            <UFormField :label="t('site_events.ranking')">
                <USelect :model-value="set.rank_by" :items="props.stats[set.stat].map(value => ({ value, label: t('site_events.ranks.' + value) }))"
                    class="w-full" @update:model-value="update(index, { rank_by: $event })" />
            </UFormField>
            <div class="space-y-2">
                <UFormField v-if="set.stat === 'achievement'" :label="t('site_events.achievement_id')" required>
                    <UInput type="number" :min="1" class="w-full" :model-value="set.achievement_id ?? undefined"
                        @update:model-value="update(index, { achievement_id: Number($event) || null })" />
                </UFormField>
                <template v-else>
                    <UFormField :label="t('site_events.activity')" :required="set.stat === 'milestone_kills'"
                        :error="set.activity_type_id && !activities.some(a => a.value === String(set.activity_type_id)) ? t('site_events.errors.activity') : undefined">
                        <USelect :model-value="set.activity_type_id ? String(set.activity_type_id) : set.stat === 'milestone_kills' ? undefined : 'all'"
                            :items="set.stat === 'milestone_kills' ? activities : anyActivity" :placeholder="t('site_events.choose_activity')" class="w-full"
                            @update:model-value="update(index, { activity_type_id: $event === 'all' ? null : Number($event), milestone_key: null })" />
                    </UFormField>
                    <UFormField v-if="set.stat === 'milestone_kills'" :label="t('site_events.milestone')" required>
                        <USelect :model-value="set.milestone_key ?? undefined" :items="milestones(set.activity_type_id)"
                            :disabled="!set.activity_type_id" :placeholder="t('site_events.choose_milestone')" class="w-full"
                            @update:model-value="update(index, { milestone_key: $event })" />
                    </UFormField>
                </template>
            </div>
            <UButton icon="i-lucide-trash-2" :aria-label="t('general.remove') + ' ' + set.key" variant="ghost" color="error"
                class="self-start justify-self-end lg:mt-6" @click="sets = sets.filter((_, i) => i !== index)" />
        </div>
        <p v-if="sets.length" class="text-sm text-muted">{{ t('site_events.key_help') }}</p>
    </section>
</template>
