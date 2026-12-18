<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ApprovedSignupRule } from '@/Types/ApprovedApplicationSites'
import { approvedApplicationLabel } from '@/utils/approvedApplicationSites'

const props = defineProps<{ purpose: 'application' | 'roster'; url: string; rules?: ApprovedSignupRule[] }>()
const { t } = useI18n()
const destination = computed(() => {
    try {
        const url = new URL(props.url)
        if (['https:', 'http:'].includes(url.protocol) && !url.username && !url.password) return url
    } catch {
        // A saved link can be invalid even if the run is still visible.
    }
    return null
})
const approvedSite = computed(() => approvedApplicationLabel(destination.value, props.rules ?? []))
const isRoster = computed(() => props.purpose === 'roster')
const label = computed(() => {
    if (approvedSite.value) {
        return t(isRoster.value ? 'external_runs.open_roster_on' : 'external_runs.apply_on', { site: approvedSite.value })
    }
    return t(isRoster.value ? 'external_runs.open_roster' : 'external_runs.apply')
})
const warningDescription = computed(() => {
    if (!destination.value) return t(isRoster.value ? 'external_runs.link_check.invalid_roster' : 'external_runs.link_check.invalid')
    return t(isRoster.value ? 'external_runs.link_check.roster_description' : 'external_runs.link_check.description')
})
const buttonProps = computed(() => isRoster.value ? {
    color: 'primary' as const, variant: 'soft' as const, icon: 'i-lucide-external-link',
    class: 'min-w-0 rounded-lg text-start dark:[--ui-primary:var(--color-brand-300)]',
    ui: { label: 'wrap-anywhere' },
} : {
    block: true, size: 'lg' as const, trailingIcon: 'i-lucide-external-link',
    class: 'min-h-11 justify-center rounded-lg', ui: { trailingIcon: 'ms-0' },
})
</script>

<template>
    <div v-if="approvedSite && destination" :class="isRoster ? 'min-w-0 text-end' : 'grid gap-2'">
        <UButton v-bind="buttonProps" :to="destination.href" external target="_blank" rel="noopener noreferrer" :label="label" />
        <p v-if="!isRoster" class="text-center text-xs leading-relaxed text-muted">{{ t('external_runs.approved_credentials') }}</p>
    </div>
    <UModal v-else :title="t('external_runs.link_check.title')" :description="warningDescription"
        :ui="{ content: 'sm:max-w-md rounded-2xl bg-elevation-1 dark:bg-elevation-2 dark:[--ui-primary:var(--color-brand-400)]', title: 'text-lg font-semibold', description: 'mt-2 text-sm leading-relaxed text-toned', footer: 'flex-col gap-2 sm:flex-row sm:justify-end' }">
        <UButton v-bind="buttonProps" :label="label" />

        <template v-if="destination" #body>
            <div class="space-y-4">
                <div class="rounded-xl bg-elevated/60 px-4 py-3 ring ring-default">
                    <p class="text-sm text-muted">{{ t('external_runs.link_check.destination') }}</p>
                    <bdi dir="ltr" class="mt-1 block font-semibold text-highlighted [overflow-wrap:anywhere]">{{ destination.host }}</bdi>
                    <p dir="ltr" class="mt-1 max-h-24 overflow-y-auto text-start font-mono text-xs leading-relaxed text-muted [overflow-wrap:anywhere]">{{ destination.href }}</p>
                </div>
                <p class="flex items-start gap-2.5 text-sm leading-relaxed text-toned">
                    <UIcon name="i-lucide-shield-alert" aria-hidden="true" class="mt-0.5 size-5 shrink-0 text-warning" />
                    {{ t('external_runs.link_check.credentials') }}
                </p>
            </div>
        </template>

        <template #footer="{ close }">
            <UButton color="neutral" variant="outline" class="min-h-10 w-full justify-center rounded-lg sm:w-auto"
                :label="t('external_runs.link_check.stay')" @click="close()" />
            <UButton v-if="destination" :to="destination.href" external target="_blank" rel="noopener noreferrer"
                trailing-icon="i-lucide-external-link" class="min-h-10 w-full justify-center rounded-lg sm:w-auto"
                :label="t('external_runs.link_check.continue')" @click="close()" />
        </template>
    </UModal>
</template>
