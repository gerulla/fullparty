<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { RunCreationEditor } from '@/composables/useRunCreation'

const props = defineProps<{ editor: RunCreationEditor }>()
const { t } = useI18n()
const copy = (key: string) => t(`groups.activities.create.choices.${key}`)
const warning = computed(() => {
    const { run, form } = props.editor
    if (!run || run.status === 'draft') return null
    const makingPublic = !run.is_public && form.is_public
    const enablingGuests = !run.allow_guest_applications && form.allow_guest_applications
    if (makingPublic && enablingGuests) return copy('open_to_everyone_and_guests')
    if (makingPublic) return copy('make_public')
    if (enablingGuests) return copy('enable_guests')
    return null
})
</script>

<template>
    <UAlert v-if="warning" color="warning" variant="subtle" icon="i-lucide-triangle-alert" class="mt-4 rounded-xl"
        role="status" :title="copy('permanent_changes')" :description="warning" />
    <UAlert v-else-if="!editor.isLastStep" color="info" variant="subtle" icon="i-lucide-info" class="mt-4 rounded-xl"
        :title="copy('after_scheduling')" :description="copy(editor.form.externally_managed ? 'public_rule' : 'access_rules')" />
</template>
