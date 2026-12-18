<script setup lang="ts">
import { computed, useId } from 'vue'
import { SliderRoot, SliderThumb, SliderTrack } from 'reka-ui'
import { useI18n } from 'vue-i18n'
import type { RunCreationEditor } from '@/composables/useRunCreation'

const props = defineProps<{ editor: RunCreationEditor }>()
const { form } = props.editor
const { t } = useI18n()
const id = useId()
const key = 'groups.activities.repeats.'
const frequencies = computed(() => (['daily', 'weekly', 'fortnightly', 'monthly'] as const).map(value => ({ value, label: t(key + value) })))
const endings = computed(() => (['count', 'ongoing'] as const).map(value => ({ value, label: t(key + value) })))
const scheduledLabel = computed(() => t(key + 'scheduled_runs', props.editor.scheduledAhead))
const draftLabel = computed(() => t(key + 'draft_runs', props.editor.calendarCount - props.editor.scheduledAhead))
</script>

<template>
    <section class="mt-4 rounded-2xl bg-elevation-1 p-4 shadow-sm sm:p-6 dark:bg-elevation-3">
        <div class="flex items-center justify-between gap-4">
            <h2 class="flex items-center gap-2 text-base font-semibold text-highlighted">
                <UIcon name="i-lucide-repeat-2" class="size-5 text-muted" />
                <label :for="id">{{ t(key + 'title') }}</label>
            </h2>
            <USwitch :id="id" :model-value="!!form.frequency" :aria-controls="id + '-options'"
                @update:model-value="enabled => form.frequency = enabled ? 'weekly' : null" />
        </div>
        <div v-if="form.frequency" :id="id + '-options'"
            class="mt-4 grid items-start gap-y-5 border-t border-default pt-4 md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] md:gap-x-6">
            <UFormField :label="t(key + 'frequency')" :error="form.errors.frequency"
                :help="form.frequency === 'monthly' ? t(key + 'monthly_help') : undefined">
                <USelect v-model="form.frequency" :items="frequencies" size="lg" class="w-full" :ui="{ base: 'min-h-11 rounded-lg' }" />
            </UFormField>
            <div class="min-w-0">
                <URadioGroup v-model="form.recurrence" :legend="t(key + 'ends')" :items="endings" orientation="horizontal" variant="card" highlight
                    :ui="{ fieldset: 'grid min-w-0 grid-cols-2 gap-2', legend: 'mb-1', item: 'min-h-11 items-center gap-2 rounded-lg px-3 py-2' }" />
                <p v-if="form.recurrence === 'ongoing'" class="mt-1 text-sm text-muted">
                    {{ t(key + 'calendar_window', { count: editor.occurrencesAhead }) }}
                </p>
            </div>
            <UFormField v-if="form.recurrence === 'count'" class="md:col-span-2" :label="t(key + 'number')"
                :help="t(key + 'count_help', { max: editor.maxFixedOccurrences })" :error="form.errors.occurrences || (Number(form.occurrences) > editor.maxFixedOccurrences && t(key + 'count_help', { max: editor.maxFixedOccurrences }))">
                <UInput v-model.number="form.occurrences" type="number" min="2" :max="editor.maxFixedOccurrences" step="1" size="lg" class="w-full" :ui="{ base: 'min-h-11 rounded-lg' }" />
            </UFormField>
            <div v-if="editor.calendarCount >= 2" class="grid gap-5 border-t border-default pt-5 md:col-span-2 md:grid-cols-2 md:items-center md:gap-8">
                <div class="min-w-0">
                    <p :id="id + '-ahead-label'" class="text-sm font-semibold text-highlighted">{{ t(key + 'schedule_ahead') }}</p>
                    <SliderRoot :model-value="[editor.scheduledAhead]" :min="0" :max="editor.calendarCount" :step="1" thumb-alignment="overflow"
                        class="relative mx-3 flex h-11 cursor-pointer touch-none items-center select-none"
                        @update:model-value="values => { if (values?.length) editor.scheduledAhead = values[0] }">
                        <SliderTrack class="flex h-2 w-full gap-0.5" aria-hidden="true">
                            <span v-for="run in editor.calendarCount" :key="run" class="flex-1 rounded-xs"
                                :class="run <= editor.scheduledAhead ? 'bg-primary' : 'bg-accented dark:bg-neutral-500'" />
                        </SliderTrack>
                        <SliderThumb :aria-labelledby="id + '-ahead-label'" :aria-valuetext="scheduledLabel + ' · ' + draftLabel"
                            class="block size-6 cursor-grab rounded-full border-[3px] border-primary bg-default shadow-sm outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 focus-visible:ring-offset-default active:cursor-grabbing" />
                    </SliderRoot>
                    <div aria-hidden="true" class="flex flex-wrap justify-between gap-x-3 text-sm font-medium tabular-nums">
                        <span class="text-primary">{{ scheduledLabel }}</span>
                        <span class="text-muted">{{ draftLabel }}</span>
                    </div>
                    <p v-if="form.errors.scheduled_ahead" role="alert" class="mt-1 text-sm text-error">{{ form.errors.scheduled_ahead }}</p>
                </div>
                <USwitch :model-value="editor.scheduledAhead > 0 && form.auto_schedule" :disabled="editor.scheduledAhead === 0"
                    :label="t(key + 'auto_schedule')" :description="t(key + (editor.scheduledAhead > 0 ? 'auto_help' : 'auto_disabled_help'))"
                    class="flex-row-reverse items-start justify-between gap-3" @update:model-value="form.auto_schedule = $event"
                    :ui="{ wrapper: 'ms-0 flex-1', label: 'font-semibold', container: 'mt-0.5 shrink-0' }" />
            </div>
        </div>
    </section>
</template>
