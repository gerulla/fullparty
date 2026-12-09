<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { RunInviteCharacter } from '@/Types/ActivityManagement'
import { useRunOverviewPreferences } from '@/composables/useRunOverviewPreferences'
import { displayActivityPartyLabel } from '@/utils/activityPartyLabels'
import { translateCharacterClassName, translatePhantomJobName } from '@/utils/characterJobTranslations'
import { localizedValue } from '@/utils/localizedValue'

const props = defineProps<{ character: RunInviteCharacter; userId: number }>()
const { t, locale } = useI18n()
const { numberedSecondaryPartiesEnabled } = useRunOverviewPreferences()
const partyLabel = computed(() => {
    const party = props.character.party
    return party && displayActivityPartyLabel(party.key, localizedValue(party.label, locale.value) || party.key,
        numberedSecondaryPartiesEnabled.value, t('groups.activities.overview.board.party_label'))
})
const jobs = computed(() => {
    const { character_class: job, phantom_job: phantom } = props.character
    return [
        ...(job ? [{ icon: job.icon_url, label: translateCharacterClassName(t, job, job.name) }] : []),
        ...(phantom ? [{ icon: phantom.icon_url, label: translatePhantomJobName(t, phantom, phantom.name) }] : []),
    ]
})
</script>

<template>
    <span class="flex min-w-0 items-center gap-3">
        <UAvatar :src="character.avatar_url || undefined" :alt="character.name || undefined" size="lg" class="shrink-0" />
        <span class="min-w-0">
            <span class="block text-sm font-semibold leading-snug text-highlighted wrap-anywhere">{{ character.name || t('run_operations.participant', { id: userId }) }}<span v-if="character.world" class="font-normal text-toned">@{{ character.world }}</span></span>
            <span v-if="partyLabel || jobs.length" class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs font-medium text-toned">
                <span v-if="partyLabel" class="inline-flex items-center gap-1">
                    <UIcon name="i-lucide-users-round" class="size-3.5 text-muted" />{{ partyLabel }}
                </span>
                <span v-for="job in jobs" :key="job.label" class="inline-flex items-center gap-1">
                    <img v-if="job.icon" :src="job.icon" alt="" class="size-4 shrink-0 object-contain" />{{ job.label }}
                </span>
            </span>
        </span>
    </span>
</template>
