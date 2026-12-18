<script setup lang="ts">
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import type { ApplicationQuestion } from '@/Types/ActivityApplications'
import { localizedValue } from '@/utils/localizedValue'
import { formatApplicationAnswerSummary } from '@/utils/applicationAnswerSummary'
import { translateRaidPositionName } from '@/utils/characterJobTranslations'
import { isAnyHolsterSelection, submittedHolsterLoadouts } from '@/utils/holsterPlanner'
import ApplicationJobAnswer from './ApplicationJobAnswer.vue'
import HolsterSelectionList from '@/components/Shared/Holsters/HolsterSelectionList.vue'

const props = defineProps<{ questions: ApplicationQuestion[]; answers: Record<string, unknown> }>()
const { t, locale } = useI18n()
const page = usePage()
const fallbackLocale = computed(() => String(page.props.locale?.fallback ?? 'en'))
const label = (question: ApplicationQuestion) => localizedValue(question.label, locale.value, fallbackLocale.value) || question.key
const isRaidPosition = (question: ApplicationQuestion) => question.source === 'raid_positions' || question.key.includes('raid_position')
const isHolster = (question: ApplicationQuestion) => question.type === 'holster_pair_list' || question.source === 'bozja_holsters'

function optionLabel(question: ApplicationQuestion, key: string) {
    const option = question.options.find(option => option.key === key)
    const name = localizedValue(option?.label, locale.value, fallbackLocale.value) || key
    return option && key !== 'any' && isRaidPosition(question) ? translateRaidPositionName(t, { name, key }, name) : name
}

const jobAnswers = computed(() => props.questions.flatMap(question => {
    const source = question.source
    if (source !== 'character_classes' && source !== 'phantom_jobs') return []
    const value = props.answers[question.key]
    const keys = (Array.isArray(value) ? value : [value])
        .filter(entry => (typeof entry === 'string' && entry !== '') || typeof entry === 'number').map(String)
    const items = keys.map(key => {
        const option = question.options.find(option => option.key === key)
        return { ...option?.meta, label: localizedValue(option?.label, locale.value, fallbackLocale.value) || key }
    })
    return [{ source, key: question.key, label: label(question), items } as const]
}).sort((a, b) => Number(a.source === 'phantom_jobs') - Number(b.source === 'phantom_jobs')))

const holsterAnswers = computed(() => props.questions.filter(isHolster).map(question => {
    const value = props.answers[question.key]
    return {
        key: question.key, label: label(question), any: value === 'any' || isAnyHolsterSelection(value),
        selections: submittedHolsterLoadouts(value, question.type === 'holster_pair_list', question.options, locale.value, fallbackLocale.value),
    }
}))
const details = computed(() => props.questions
    .filter(question => question.source !== 'character_classes' && question.source !== 'phantom_jobs' && !isHolster(question))
    .sort((a, b) => Number(isRaidPosition(b)) - Number(isRaidPosition(a)))
    .map(question => {
        const summary = formatApplicationAnswerSummary(question, props.answers[question.key], optionLabel, t)
        return {
            key: question.key, label: label(question), value: summary?.value,
            fullWidth: question.type === 'textarea' || (question.type === 'text' && summary?.isLongText),
            affirmative: question.type === 'boolean' && summary?.value === t('general.yes'),
        }
    }))
</script>

<template>
    <div class="space-y-5 text-sm">
        <ApplicationJobAnswer v-for="answer in jobAnswers" :key="answer.key" :source="answer.source" large
            :label="answer.label" :items="answer.items" />
        <section v-for="answer in holsterAnswers" :key="answer.key" class="space-y-2.5">
            <h3 class="text-sm font-medium text-default wrap-anywhere">{{ answer.label }}</h3>
            <HolsterSelectionList v-if="answer.any || answer.selections.length" :any-selected="answer.any" :selections="answer.selections" />
            <p v-else class="text-muted">{{ t('forms.no_answer') }}</p>
        </section>
        <dl v-if="details.length" class="grid grid-cols-1 gap-x-6 gap-y-5 @sm:grid-cols-2">
            <div v-for="answer in details" :key="answer.key" class="min-w-0" :class="{ 'col-span-full': answer.fullWidth }">
                <dt class="mb-1.5 text-sm font-medium text-default wrap-anywhere">{{ answer.label }}</dt>
                <dd class="text-base whitespace-pre-line wrap-anywhere" :class="!answer.value ? 'text-muted' : answer.affirmative ? 'text-success' : 'text-highlighted'">
                    {{ answer.value || t('forms.no_answer') }}
                </dd>
            </div>
        </dl>
    </div>
</template>
