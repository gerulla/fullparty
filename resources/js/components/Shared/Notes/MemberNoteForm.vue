<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { MemberNote } from '@/Types/Groups'
import type { useMemberNotes } from '@/composables/useMemberNotes'
import { memberNoteLimits } from '@/utils/memberNoteLimits'

const props = defineProps<{ notes: ReturnType<typeof useMemberNotes>; editing?: MemberNote }>()
const emit = defineEmits<{ cancel: [] }>()
const { t } = useI18n()
const { noteForm, noteUpdateForm, member, severityOptions } = props.notes
const form = computed(() => props.editing ? noteUpdateForm : noteForm)

function submit() {
    if (form.value.processing) return
    if (props.editing) props.notes.submitNoteUpdate(props.editing)
    else props.notes.submitNote()
}
</script>

<template>
    <form class="space-y-4" @submit.prevent="submit">
        <UFormField :label="t('groups.members.notes.fields.body.label')" :error="form.errors.body">
            <UTextarea v-model="form.body" autofocus class="w-full" :rows="4" :maxlength="memberNoteLimits.body"
                :ui="{ base: 'rounded-lg text-base' }" :placeholder="t('groups.members.notes.fields.body.placeholder')" />
        </UFormField>
        <UFormField :label="t('general.severity')" :error="form.errors.severity">
            <USelect v-model="form.severity" :items="severityOptions" value-key="value" class="w-full sm:w-56"
                :ui="{ base: 'rounded-lg', content: 'rounded-lg', item: 'rounded-md' }" />
        </UFormField>
        <UFormField v-if="member?.notes.can_share" orientation="horizontal" :label="t('groups.members.notes.fields.shared.label')"
            :description="t('groups.members.notes.fields.shared.help')">
            <USwitch v-model="form.is_shared_with_groups" />
        </UFormField>
        <div class="flex justify-end gap-2">
            <UButton type="button" color="neutral" variant="ghost" class="rounded-lg" :disabled="form.processing"
                :label="t('general.cancel')" @click="emit('cancel')" />
            <UButton type="submit" class="rounded-lg" :loading="form.processing"
                :label="editing ? t('general.save') : t('groups.members.notes.create.submit')" />
        </div>
    </form>
</template>
