<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import axios from 'axios'
import { route } from 'ziggy-js'
import { useI18n } from 'vue-i18n'
import type { ReportTarget } from '@/Types/Reports'

const props = defineProps<{ target: ReportTarget; guestSubmitUrl?: string; dialog?: boolean }>()
const emit = defineEmits<{ busy: [value: boolean]; submitted: []; close: [] }>()
const { t } = useI18n()
const reason = ref('')
const details = ref('')
const busy = ref(false)
const error = ref('')
const submitted = ref(false)
const confirmation = ref<HTMLElement | null>(null)
const reasons = computed(() => ['harassment', 'hate', 'sexual_content', 'violence', 'spam', 'privacy', 'scam', 'other']
    .map(value => ({ value, label: t('reports.reasons.' + value) })))
const ready = computed(() => Boolean(reason.value && (reason.value !== 'other' || details.value.trim())))
const guestClient = axios.create()

async function submit() {
    if (!ready.value || busy.value || submitted.value) return
    busy.value = true
    emit('busy', true)
    error.value = ''
    try {
        // Public resource reports use their own host and bypass the signed-in login interceptor.
        await (props.guestSubmitUrl ? guestClient : axios).post(props.guestSubmitUrl ?? route('reports.store'), {
            target_type: props.target.type, target_id: props.target.id, reason: reason.value,
            details: reason.value === 'other' ? details.value.trim() : null,
        })
        submitted.value = true
        emit('submitted')
        await nextTick()
        confirmation.value?.focus()
    } catch (cause) {
        const status = axios.isAxiosError(cause) ? cause.response?.status : undefined
        error.value = t(status === 429 ? 'reports.errors.rate_limit' : status === 419 ? 'reports.errors.session_expired' : 'reports.errors.submit')
    } finally {
        busy.value = false
        emit('busy', false)
    }
}
</script>

<template>
    <div class="space-y-5">
        <div class="flex items-center gap-3 rounded-xl bg-elevation-2 px-4 py-3 dark:bg-elevation-4">
            <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-elevation-1 text-primary dark:bg-elevation-3">
                <UIcon name="i-lucide-flag" class="size-5" />
            </span>
            <div class="min-w-0">
                <p class="text-xs font-medium text-muted">{{ t('reports.types.' + target.type) }}</p>
                <p class="mt-0.5 break-words font-semibold text-highlighted">{{ target.label || '#' + target.id }}</p>
            </div>
        </div>

        <div v-if="submitted" ref="confirmation" tabindex="-1" class="space-y-5 outline-none">
            <div role="status" class="flex items-start gap-3">
                <UIcon name="i-lucide-circle-check" class="mt-0.5 size-5 shrink-0 text-success" />
                <p class="text-sm/6">{{ t(guestSubmitUrl ? 'reports.guest_thanks' : 'reports.thanks') }}</p>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2">
                <UButton v-if="!guestSubmitUrl" :to="route('reports.index')" icon="i-lucide-list" :variant="dialog ? 'ghost' : 'solid'"
                    class="rounded-lg" :label="t('reports.mine.title')" @click="emit('close')" />
                <UButton v-if="dialog" color="neutral" variant="soft" class="rounded-lg" :label="t('reports.close')" @click="emit('close')" />
            </div>
        </div>

        <form v-else class="space-y-5" @submit.prevent="submit">
            <URadioGroup v-model="reason" :legend="t('reports.reason')" :items="reasons" :disabled="busy" variant="card"
                :ui="{ fieldset: 'grid gap-2 sm:grid-cols-2', legend: 'mb-2 text-base font-semibold text-highlighted', item: 'min-h-11 items-center rounded-lg p-3 transition-colors hover:bg-elevated/60', label: 'leading-snug' }" />
            <UFormField v-if="reason === 'other'" :label="t('reports.details')" required>
                <UTextarea v-model="details" :maxlength="3000" :rows="4" required :disabled="busy"
                    class="w-full" :ui="{ base: 'rounded-lg bg-default' }" />
            </UFormField>
            <p v-if="guestSubmitUrl" class="text-sm/6 text-muted">{{ t('reports.guest_notice') }}</p>
            <UAlert v-if="error" color="error" variant="soft" icon="i-lucide-circle-alert" :description="error" class="rounded-lg" />
            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-muted pt-4">
                <UButton v-if="dialog" color="neutral" variant="ghost" :disabled="busy" class="rounded-lg" :label="t('reports.close')" @click="emit('close')" />
                <UButton type="submit" icon="i-lucide-send" :loading="busy" :disabled="!ready || busy"
                    size="lg" class="rounded-lg" :label="t('reports.submit')" />
            </div>
        </form>
    </div>
</template>
