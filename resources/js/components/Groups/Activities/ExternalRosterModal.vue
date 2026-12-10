<script setup lang="ts">
import axios from 'axios'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { ActivityDetails } from '@/Types/ActivityManagement'

const props = defineProps<{ activity: ActivityDetails; groupSlug: string }>()
const emit = defineEmits<{ close: []; saved: [] }>()
const { t } = useI18n()
const published = props.activity.status !== 'scheduled'
const url = ref(props.activity.external_roster?.url ?? '')
const message = ref(props.activity.external_roster?.message ?? '')
const file = ref<File | null>(null)
const remove = ref(false)
const busy = ref(false)
const errors = ref<Record<string, string[]>>({})
const onFile = (event: Event) => { file.value = (event.target as HTMLInputElement).files?.[0] ?? null }

async function save() {
    if (busy.value) return
    busy.value = true
    errors.value = {}
    const data = new FormData()
    data.set('publish', published ? '0' : '1')
    data.set('url', url.value.trim())
    data.set('message', message.value.trim())
    data.set('remove_image', remove.value ? '1' : '0')
    if (file.value) data.set('image', file.value)
    try {
        await axios.post(route('groups.dashboard.activities.external-roster', { group: props.groupSlug, activity: props.activity.id }), data)
        emit('saved')
    } catch (error) {
        errors.value = axios.isAxiosError(error) && error.response?.data?.errors || { roster: [t('external_runs.save_error')] }
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <UModal open :dismissible="!busy" :close="!busy"
        :title="t(published ? 'external_runs.edit_roster' : 'external_runs.publish_roster')" :description="t('external_runs.roster_help')"
        :ui="{ content: 'rounded-2xl bg-elevation-1 dark:bg-elevation-2 dark:[--ui-primary:var(--color-brand-400)]', title: 'text-lg font-semibold' }"
        @update:open="value => { if (!value && !busy) emit('close') }">
        <template #body>
            <form id="external-roster" class="space-y-5" @submit.prevent="save">
                <UFormField :label="t('external_runs.image')" :error="errors.image?.[0]">
                    <img v-if="activity.external_roster?.image_url && !remove" :src="activity.external_roster.image_url" :alt="t('external_runs.roster')" class="mb-2 max-h-36 rounded-lg" />
                    <input type="file" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm file:me-3 file:rounded-md file:bg-elevated file:px-3 file:py-2" @change="onFile" />
                    <UCheckbox v-if="activity.external_roster?.image_url" v-model="remove" class="mt-2" :label="t('external_runs.remove_image')" />
                </UFormField>
                <UFormField :label="t('external_runs.roster_url')" :error="errors.url?.[0]"><UInput v-model="url" type="url" placeholder="https://…" class="w-full" /></UFormField>
                <UFormField :label="t('external_runs.message')" :error="errors.message?.[0]"><UTextarea v-model="message" :maxlength="5000" class="w-full" /></UFormField>
                <UAlert v-if="errors.roster" color="error" variant="subtle" :title="errors.roster[0]" />
            </form>
        </template>
        <template #footer><div class="flex w-full justify-end gap-2">
            <UButton color="neutral" variant="outline" :disabled="busy" :label="t('general.cancel')" @click="emit('close')" />
            <UButton type="submit" form="external-roster" :loading="busy" :label="t(published ? 'general.save' : 'external_runs.publish_roster')" />
        </div></template>
    </UModal>
</template>
