<script setup lang="ts">
import axios from 'axios'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { RunNonMember } from '@/Types/ActivityRoster'
import { localizedValue } from '@/utils/localizedValue'

const props = defineProps<{ group: string; activity: number }>()
const emit = defineEmits<{ close: [] }>()
const { t, locale } = useI18n()
const copy = 'run_operations.non_members.'
const players = ref<RunNonMember[]>([])
const loading = ref(true)
const failed = ref(false)
const onlyUnlinked = ref(false)
const unlinked = computed(() => players.value.filter(player => !player.discord_linked))
const visible = computed(() => onlyUnlinked.value ? unlinked.value : players.value)

async function load() {
    loading.value = true
    failed.value = false
    try {
        const { data } = await axios.get<{ players: RunNonMember[] }>(route('groups.dashboard.activities.non-members', {
            group: props.group, activity: props.activity,
        }))
        players.value = data.players
    } catch {
        failed.value = true
    } finally {
        loading.value = false
    }
}
onMounted(load)
</script>

<template>
    <UModal :open="true" :title="t(copy + 'title')" :description="t(copy + 'description')"
        :ui="{ content: 'w-[calc(100%-2rem)] max-w-lg rounded-2xl', body: 'min-h-0 overflow-y-auto' }"
        @update:open="!$event && emit('close')">
        <template #body>
            <div v-if="loading" class="space-y-2" role="status" :aria-label="t('general.loading')">
                <USkeleton v-for="i in 3" :key="i" class="h-14 rounded-xl" />
            </div>
            <div v-else-if="failed" class="flex items-center justify-between gap-3">
                <span role="alert">{{ t('run_operations.load_error') }}</span>
                <UButton color="neutral" variant="outline" :label="t('general.try_again')" @click="load" />
            </div>
            <p v-else-if="!players.length" class="py-4 text-center text-sm text-muted">{{ t(copy + 'empty') }}</p>
            <template v-else>
                <div class="mb-4 flex flex-wrap gap-2">
                    <UButton v-for="filter in [false, true]" :key="String(filter)" size="sm"
                        :color="onlyUnlinked === filter ? 'primary' : 'neutral'" :variant="onlyUnlinked === filter ? 'soft' : 'ghost'"
                        :aria-pressed="onlyUnlinked === filter" class="rounded-lg"
                        :label="t(copy + (filter ? 'without_count' : 'all_count'), { count: filter ? unlinked.length : players.length })"
                        @click="onlyUnlinked = filter" />
                </div>
                <ul class="divide-y divide-default">
                    <li v-for="player in visible" :key="player.slot_id" class="flex flex-wrap items-center gap-x-3 gap-y-2 py-3">
                        <UAvatar :src="player.avatar_url || undefined" :alt="player.name" size="md" />
                        <div class="min-w-32 flex-1">
                            <p class="font-semibold text-highlighted">{{ player.name }}</p>
                            <p class="text-sm text-muted">{{ [player.world, player.kind !== 'roster' ? t(copy + player.kind) : null,
                                player.kind !== 'bench' ? localizedValue(player.party, locale, 'en') : null,
                                player.guest ? t('groups.activities.management.queue.guest_badge') : null].filter(Boolean).join(' · ') }}</p>
                        </div>
                        <UBadge :color="player.discord_linked ? 'neutral' : 'warning'" variant="subtle"
                            :icon="player.discord_linked ? 'i-lucide-link' : 'i-lucide-unlink'"
                            :label="t(copy + (player.discord_linked ? 'linked' : 'unlinked'))" />
                    </li>
                </ul>
                <p v-if="!visible.length" class="py-4 text-sm text-muted">{{ t(copy + 'all_linked') }}</p>
            </template>
        </template>
    </UModal>
</template>
