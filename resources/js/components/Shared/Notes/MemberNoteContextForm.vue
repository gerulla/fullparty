<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { memberNoteLimits } from '@/utils/memberNoteLimits'

const body = defineModel<string>({ required: true })
defineProps<{ error?: string; processing: boolean; editing?: boolean }>()
const emit = defineEmits<{ cancel: []; save: [] }>()
const { t } = useI18n()
</script>

<template>
    <form class="space-y-3" @submit.prevent="!processing && emit('save')">
        <UFormField :label="t('groups.members.notes.addenda.form.label')" :error="error">
            <UTextarea v-model="body" autofocus class="w-full" :rows="3" :maxlength="memberNoteLimits.addendum"
                :ui="{ base: 'rounded-lg' }" :placeholder="t('groups.members.notes.addenda.form.placeholder')" />
        </UFormField>
        <div class="flex justify-end gap-2">
            <UButton type="button" class="rounded-lg" color="neutral" variant="ghost" :disabled="processing"
                :label="t('general.cancel')" @click="emit('cancel')" />
            <UButton type="submit" class="rounded-lg" :loading="processing"
                :label="editing ? t('general.save') : t('groups.members.notes.actions.save_context')" />
        </div>
    </form>
</template>
