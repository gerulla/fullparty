<script setup lang="ts">
import { usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { RunCreationEditor } from '@/composables/useRunCreation'
import type { DatacenterLookup } from '@/Types/Groups'
import { activityTextLimits } from '@/utils/activityTextLimits'

const props = defineProps<{ editor: RunCreationEditor }>()
const { t, locale } = useI18n()
const { form, fields } = props.editor
const page = usePage<{ lookups: { datacenters: DatacenterLookup[] } }>()
const datacenterGroups = computed(() => {
    const datacenters = page.props.lookups.datacenters
    const regions = new Set(datacenters.map(dc => dc.region))
    return Array.from(regions, region => {
        const options = datacenters.filter(dc => dc.region === region)
            .sort((a, b) => a.label.localeCompare(b.label, locale.value))
        return region ? [{ type: 'label' as const, label: t(`groups.index.create_flow.datacenter.regions.${region}`) }, ...options] : options
    })
})
const field = (name: string) => t(`groups.activities.create.fields.${name}.label`)
</script>

<template>
    <div class="space-y-6">
        <div class="grid gap-5 rounded-2xl bg-elevation-1 p-4 shadow-sm sm:grid-cols-2 sm:p-6 dark:bg-elevation-3">
            <UFormField :label="field('title')" :error="form.errors.title" :class="{ 'sm:col-span-2': !fields.progPointItems.length }">
                <UInput v-model="form.title" :maxlength="activityTextLimits.title" :placeholder="editor.selected && editor.activityName(editor.selected)"
                    size="lg" class="w-full" :ui="{ base: 'rounded-lg' }" />
            </UFormField>
            <UFormField v-if="fields.progPointItems.length" :label="field('prog_point')" :error="form.errors.target_prog_point_key">
                <USelectMenu :model-value="form.target_prog_point_key" :items="fields.progPointItems" value-key="value" clear
                    :placeholder="t('groups.activities.create.fields.prog_point.placeholder')" size="lg" class="w-full"
                    :ui="{ base: 'rounded-lg', content: 'rounded-xl' }" @update:model-value="form.target_prog_point_key = $event ?? null" />
            </UFormField>
            <UFormField :label="field('organizer')" :required="!editor.run || !!editor.run.organized_by_character_id" :error="form.errors.organized_by_character_id || form.errors.organized_by_user_id"
                :description="!fields.organizerCharacterItems.length ? t('groups.activities.create.library.organizer_hint') : undefined">
                <USelectMenu :model-value="fields.selectedOrganizerCharacter" :items="fields.organizerCharacterItems"
                    :avatar="fields.selectedOrganizerCharacter?.avatar" :placeholder="editor.run?.organizer_name || t('groups.activities.create.fields.organizer.placeholder')"
                    size="lg" class="w-full" :ui="{ base: 'rounded-lg', content: 'rounded-xl' }" @update:model-value="fields.updateOrganizerCharacter" />
            </UFormField>
            <UFormField :label="field('datacenter')" :required="!editor.run || !!editor.run.datacenter" :error="form.errors.datacenter">
                <USelect v-model="form.datacenter" :items="datacenterGroups" size="lg" class="w-full"
                    :placeholder="t('groups.activities.create.fields.datacenter.placeholder')" :ui="{ base: 'rounded-lg', content: 'rounded-xl', label: 'text-xs font-semibold text-muted' }" />
            </UFormField>
        </div>
        <UFormField :label="field('notes')" :error="form.errors.notes"
            class="rounded-2xl bg-elevation-1 p-4 shadow-sm sm:p-6 dark:bg-elevation-3"
            :ui="{ label: 'text-lg font-semibold text-highlighted', container: 'mt-4' }">
            <UTextarea v-model="form.notes" :rows="3" :maxlength="activityTextLimits.notes" class="w-full" size="lg"
                :placeholder="t('groups.activities.create.fields.notes.placeholder')" :ui="{ base: 'rounded-lg' }" />
        </UFormField>
    </div>
</template>
