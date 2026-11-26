<script setup lang="ts">
import axios from 'axios'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import GuestCharacterSearch from './GuestCharacterSearch.vue'
import type { GuestCharacterSearchResult } from '@/Types/ActivityApplications'
import type { GuestJobOptions, GuestSlotCharacter, GuestSlotSearch } from '@/Types/GuestSlot'

const props = defineProps<{ search: GuestSlotSearch; sources: (string | null)[]; disabled?: boolean }>()
const emit = defineEmits<{ ready: [selection: GuestSlotCharacter | null] }>()
const { t } = useI18n()
const character = ref<GuestCharacterSearchResult | null>(null)
const jobs = ref<GuestJobOptions | null>(null)
const busy = ref(false)
const error = ref('')
const attempt = ref(0)
const missingSources = computed(() => (['character_classes', 'phantom_jobs'] as const)
    .filter(source => props.sources.includes(source) && jobs.value?.[source] === null))

watch([character, attempt], async ([chosen], _, onCleanup) => {
    emit('ready', null)
    jobs.value = null
    error.value = ''
    busy.value = false
    if (!chosen) return
    const controller = new AbortController()
    onCleanup(() => controller.abort())
    const data: GuestJobOptions = { character_classes: null, phantom_jobs: null }
    if (props.sources.some(source => source === 'character_classes' || source === 'phantom_jobs')) {
        busy.value = true
        try {
            const response = await axios.get<GuestJobOptions>(route('groups.activities.guest-self-assignments.jobs', {
                group: props.search.groupSlug, activity: props.search.activityId, lodestoneId: chosen.lodestone_id,
            }), { signal: controller.signal })
            Object.assign(data, response.data)
        } catch (failure) {
            if (controller.signal.aborted) return
            // The endpoint returns null categories for Lodestone failures. A run/ownership denial must block selection.
            if (axios.isAxiosError(failure) && failure.response && failure.response.status < 500) {
                error.value = failure.response.data?.errors?.['guest_applicant.lodestone_id']?.[0]
                    ?? t('groups.activities.application.form.guest_search_failed')
                return
            }
        } finally {
            if (!controller.signal.aborted) busy.value = false
        }
    }
    if (controller.signal.aborted) return
    jobs.value = data
    emit('ready', { character: chosen, jobs: data })
}, { flush: 'sync' })
</script>

<template>
    <div class="space-y-4">
        <GuestCharacterSearch v-model="character" :group-slug="search.groupSlug" :activity-id="search.activityId"
            :worlds="search.worlds" :disabled="disabled" />
        <p v-if="busy" role="status" class="flex items-center gap-2 text-sm text-muted">
            <UIcon name="i-lucide-loader-circle" class="size-4 animate-spin motion-reduce:animate-none" />
            {{ t('groups.activities.overview.self_signup.guest.loading_jobs') }}
        </p>
        <UAlert v-else-if="error" color="error" variant="soft" :title="error"
            :actions="[{ label: t('general.try_again'), onClick: () => attempt++ }]" />
        <UAlert v-else-if="missingSources.length" color="warning" variant="soft" icon="i-lucide-triangle-alert"
            :title="t('groups.activities.overview.self_signup.guest.manual_jobs')"
            :description="missingSources.map(source => t('groups.activities.overview.self_signup.guest.' + source)).join(' ')" />
    </div>
</template>
