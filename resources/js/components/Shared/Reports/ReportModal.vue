<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ReportTarget } from '@/Types/Reports'
import ReportSubmissionForm from './ReportSubmissionForm.vue'

defineProps<{ open?: boolean; target: ReportTarget; guestSubmitUrl?: string }>()
const emit = defineEmits<{ 'update:open': [open: boolean]; close: [submitted: boolean]; submitted: []; 'after:leave': [] }>()
const { t } = useI18n()
const busy = ref(false)
const submitted = ref(false)
function close() {
    if (busy.value) return
    emit('update:open', false)
    emit('close', submitted.value)
}
function onSubmitted() {
    submitted.value = true
    emit('submitted')
}
</script>

<template>
    <UModal :open="open" :title="t(submitted ? 'reports.thanks_title' : 'reports.title')"
        :description="submitted ? undefined : t('reports.description')" :dismissible="!busy" :close="!busy"
        :ui="{ content: 'rounded-2xl bg-elevation-1 shadow-xl sm:max-w-xl dark:bg-elevation-3 dark:[--ui-primary:var(--color-brand-400)]', header: 'border-0 pb-0 sm:pb-0', title: 'text-xl font-semibold', body: 'pt-4 sm:pt-5' }"
        @update:open="value => { if (!value) close() }" @after:leave="emit('after:leave')">
        <template #body>
            <ReportSubmissionForm :target="target" :guest-submit-url="guestSubmitUrl" dialog @busy="busy = $event" @submitted="onSubmitted" @close="close" />
        </template>
    </UModal>
</template>
