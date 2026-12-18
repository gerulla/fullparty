<script setup lang="ts">
import axios from 'axios'
import { computed, onMounted, ref } from 'vue'
import { route } from 'ziggy-js'
import { useI18n } from 'vue-i18n'
import { useToast } from '@nuxt/ui/composables'
import type { RecurringRunOptions } from '@/Types/ActivityManagement'

const props = defineProps<{ groupSlug: string; activityId: number; previewData?: RecurringRunOptions }>()
const open = defineModel<boolean>('open', { required: true })
const emit = defineEmits<{ saved: [] }>()
const { t } = useI18n()
const toast = useToast()
const key = 'run_operations.'
const repeats = 'groups.activities.repeats.'
const initial = ref<RecurringRunOptions | null>(null)
const mode = ref<'ongoing' | 'count' | 'stop'>('ongoing')
const remaining = ref(1)
const ahead = ref(0)
const automatic = ref(false)
const reviewing = ref(false)
const saving = ref(false)
const loading = ref(false)
const error = ref('')
const choices = computed(() => [
    { value: 'count', label: t(repeats + 'count') },
    { value: 'ongoing', label: t(repeats + 'ongoing') },
    { value: 'stop', label: t(key + 'stop') },
])
const windowSize = computed(() => mode.value === 'ongoing' ? initial.value?.rolling_window ?? 8 : Number(remaining.value))
const countValid = computed(() => mode.value !== 'count' || (Number.isInteger(remaining.value) && remaining.value >= 1 && remaining.value <= (initial.value?.max_fixed ?? 16)))
const scheduled = computed({ get: () => Math.min(ahead.value, Math.max(0, windowSize.value)), set: value => { ahead.value = value } })
const cancellations = computed(() => mode.value === 'ongoing' ? 0 : Math.max(0, (initial.value?.future_count ?? 0) - (mode.value === 'stop' ? 0 : remaining.value)))

async function load() {
    loading.value = true
    try {
        const data = props.previewData ?? (await axios.get<RecurringRunOptions>(route('groups.dashboard.activities.series.show', [props.groupSlug, props.activityId]))).data
        initial.value = data
        mode.value = data.mode
        remaining.value = Math.max(1, Math.min(data.remaining ?? data.future_count, data.max_fixed))
        ahead.value = data.scheduled_ahead
        automatic.value = data.auto_schedule
    } catch { error.value = t(key + 'load_error') }
    finally { loading.value = false }
}
async function submit() {
    if (!initial.value || saving.value || !countValid.value) return
    if (!reviewing.value && (cancellations.value > 0 || mode.value === 'stop')) {
        reviewing.value = true
        return
    }
    if (props.previewData) {
        toast.add({ title: t(key + 'preview_finished'), color: 'success', icon: 'i-lucide-check' })
        open.value = false
        return
    }
    error.value = ''
    saving.value = true
    try {
        await axios.patch(route('groups.dashboard.activities.series.update', [props.groupSlug, props.activityId]), {
            revision: initial.value.revision, mode: mode.value, remaining: remaining.value,
            scheduled_ahead: scheduled.value, auto_schedule: automatic.value && scheduled.value > 0,
        })
        toast.add({ color: 'success', icon: 'i-lucide-check', title: t(key + 'saved') })
        emit('saved')
        open.value = false
    } catch (reason) {
        reviewing.value = false
        if (axios.isAxiosError(reason) && reason.response?.status === 409) {
            await load()
            error.value = t(key + 'stale')
        } else {
            const message = axios.isAxiosError(reason) ? Object.values(reason.response?.data?.errors ?? {}).flat()[0] : null
            error.value = typeof message === 'string' ? message : t(key + 'save_error')
        }
    } finally { saving.value = false }
}
onMounted(load)
</script>

<template>
    <UModal v-model:open="open" :title="t('groups.activities.management.recurring_options')" :dismissible="!saving" :close="!saving"
        :ui="{ content: 'rounded-2xl dark:[--ui-primary:var(--color-brand-400)]', body: 'space-y-5 overflow-y-auto', footer: 'justify-end' }">
        <template #body>
            <p v-if="previewData" class="text-sm text-muted">{{ t(key + 'preview_sample') }}</p>
            <UAlert v-if="error" color="error" variant="soft" :title="error">
                <template v-if="!initial" #actions><UButton variant="link" :label="t('groups.activities.management.messages.retry')" @click="load" /></template>
            </UAlert>
            <USkeleton v-if="loading" class="h-28 rounded-xl" />
            <template v-else-if="initial">
                <p class="flex items-center gap-2 text-sm font-medium text-toned"><UIcon name="i-lucide-calendar-sync" class="size-5 text-primary" />
                    {{ t(repeats + initial.frequency) }} · {{ t(key + 'on_calendar', { count: initial.future_count }) }}
                </p>
                <template v-if="!reviewing">
                    <URadioGroup v-model="mode" :items="choices" :legend="t(repeats + 'ends')" variant="card" highlight
                        :ui="{ fieldset: 'grid gap-2 sm:grid-cols-3', item: 'rounded-xl px-3 py-2.5', legend: 'mb-2' }" />
                    <UFormField v-if="mode === 'count'" :label="t(key + 'remaining')" :help="t(key + 'remaining_help', { max: initial.max_fixed })">
                        <UInputNumber v-model="remaining" :min="1" :max="initial.max_fixed" class="w-full" />
                    </UFormField>
                    <template v-if="mode !== 'stop' && countValid">
                        <div class="space-y-3 rounded-xl bg-elevated p-4">
                            <label class="flex justify-between gap-3 text-sm font-semibold text-highlighted">
                                {{ t(repeats + 'schedule_ahead') }} <span class="tabular-nums">{{ scheduled }} / {{ windowSize }}</span>
                            </label>
                            <USlider v-model="scheduled" :min="0" :max="windowSize" :step="1" :aria-label="t(repeats + 'schedule_ahead')" />
                            <p class="text-sm text-muted">{{ t(key + 'ahead_help') }}</p>
                        </div>
                        <USwitch :model-value="scheduled > 0 && automatic" @update:model-value="automatic = $event" :disabled="scheduled === 0" :label="t(repeats + 'auto_schedule')" :description="t(repeats + 'auto_help')"
                            class="flex-row-reverse justify-between gap-4" :ui="{ wrapper: 'ms-0 flex-1' }" />
                    </template>
                </template>
                <UAlert v-if="cancellations > 0 || mode === 'stop'" icon="i-lucide-calendar-x" color="warning" variant="soft"
                    :title="t(key + 'cancel_count', { count: cancellations })" :description="t(key + 'cancel_help')" />
            </template>
        </template>
        <template #footer>
            <UButton color="neutral" variant="ghost" :disabled="saving" :label="t(reviewing ? 'run_operations.back' : 'general.cancel')"
                @click="reviewing ? reviewing = false : open = false" />
            <UButton class="rounded-lg" :color="reviewing ? 'error' : 'primary'" :disabled="!initial || loading || !countValid" :loading="saving"
                :label="t(reviewing ? key + 'confirm' : (cancellations || mode === 'stop' ? key + 'review' : 'general.save'))" @click="submit" />
        </template>
    </UModal>
</template>
