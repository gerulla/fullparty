<script setup lang="ts">
import { computed, useId } from 'vue'
import { getLocalTimeZone, parseDate, today } from '@internationalized/date'
import { useI18n } from 'vue-i18n'
import type { RunCreationEditor } from '@/composables/useRunCreation'
import RunCreationRecurrence from './RunCreationRecurrence.vue'

const props = defineProps<{ editor: RunCreationEditor }>()
const { form, fields } = props.editor
const { t, locale } = useI18n()
const field = (name: string) => t(`groups.activities.create.fields.${name}.label`)
const day = computed(() => props.editor.startInput.slice(0, 10))
const hour = computed(() => props.editor.startInput.slice(11, 13))
const minute = computed(() => props.editor.startInput.slice(14, 16))
const selectedDate = computed(() => day.value ? parseDate(day.value) : undefined)
const timeHintId = useId()
const minuteItems = computed(() => {
    if (!minute.value || fields.minuteItems.some(item => item.value === minute.value)) return fields.minuteItems
    return [...fields.minuteItems, { label: minute.value, value: minute.value }].sort((a, b) => a.value.localeCompare(b.value))
})
const durationOptions = [...fields.durationPresets, 'custom'] as const
</script>

<template>
    <div class="grid gap-6 rounded-2xl bg-elevation-1 p-4 shadow-sm sm:grid-cols-2 sm:p-6 dark:bg-elevation-3">
        <section class="min-w-0">
            <h2 class="mb-3 text-base font-semibold text-highlighted">{{ field('start_date') }}</h2>
            <UCalendar :model-value="selectedDate" :min-value="today(editor.displayTimeZone ?? getLocalTimeZone())" :locale="locale" prevent-deselect
                :year-controls="false" :week-starts-on="1" :aria-label="field('start_date')" class="mx-auto w-full max-w-sm"
                :ui="{ grid: 'w-full', header: 'mb-2', cellTrigger: 'mx-auto rounded-full', headCell: 'text-muted' }"
                @update:model-value="date => { if (date) editor.setStartTime(date.toString(), hour || '00', minute || '00') }" />
            <p v-if="form.errors.starts_at" role="alert" class="mt-2 text-sm text-error">{{ form.errors.starts_at }}</p>
        </section>
        <div class="min-w-0 space-y-6 border-t border-default pt-5 sm:border-s sm:border-t-0 sm:ps-6 sm:pt-0">
            <fieldset :aria-describedby="timeHintId">
                <legend class="mb-3 font-semibold text-highlighted">
                    {{ field('start_time') }}
                    <span class="ms-1 text-sm font-normal text-muted">{{ editor.displayTimeZoneLabel }}</span>
                </legend>
                <div class="flex items-center gap-2">
                    <USelect :model-value="hour" :disabled="!day" :items="fields.hourItems" :aria-label="t('groups.activities.create.fields.start_time.hour_placeholder')"
                        class="flex-1" size="lg" :ui="{ base: 'rounded-lg' }" @update:model-value="editor.setStartTime(day, $event, minute)" />
                    <span aria-hidden="true">:</span>
                    <USelect :model-value="minute" :disabled="!day" :items="minuteItems" :aria-label="t('groups.activities.create.fields.start_time.minute_placeholder')"
                        class="flex-1" size="lg" :ui="{ base: 'rounded-lg' }" @update:model-value="editor.setStartTime(day, hour, $event)" />
                </div>
                <p v-if="editor.invalidLocalTime" :id="timeHintId" role="alert" class="mt-2 text-sm text-error">{{ t('groups.activities.create.validation.clock_change') }}</p>
                <p v-else :id="timeHintId" aria-live="polite" class="mt-2 text-sm leading-relaxed text-muted">{{ editor.timeHint }}</p>
            </fieldset>
            <fieldset>
                <legend class="mb-3 font-semibold text-highlighted">{{ field('duration') }}</legend>
                <div class="flex flex-wrap gap-2">
                    <UButton v-for="option in durationOptions" :key="option" type="button" size="lg"
                        :variant="editor.durationOption === option ? 'subtle' : 'outline'"
                        :color="editor.durationOption === option ? 'primary' : 'neutral'" :aria-pressed="editor.durationOption === option"
                        class="min-h-10 grow justify-center rounded-lg"
                        :label="option === 'custom' ? t('groups.activities.create.fields.duration.custom') : t('groups.activities.create.summary.duration_value', { count: option })"
                        @click="editor.selectDuration(option)" />
                </div>
                <UFormField v-if="editor.durationOption === 'custom'" class="mt-3"
                    :label="t('groups.activities.create.fields.duration.placeholder')" :help="t('groups.activities.create.choices.duration_help')"
                    :ui="{ labelWrapper: 'sr-only', container: 'mt-0' }">
                    <UInput v-model.number="form.duration_hours" type="number" min="1" max="24" step="0.5" required
                        size="lg" class="w-full" :ui="{ base: 'rounded-lg' }" />
                </UFormField>
                <p v-if="form.errors.duration_hours" role="alert" class="mt-2 text-sm text-error">{{ form.errors.duration_hours }}</p>
            </fieldset>
        </div>
    </div>
    <RunCreationRecurrence v-if="!editor.run" :editor="editor" />
</template>
