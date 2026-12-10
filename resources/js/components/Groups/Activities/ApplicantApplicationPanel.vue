<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { usePage } from '@inertiajs/vue3';
import type { QueueApplication } from '@/Types/ActivityQueue';
import type { LocalizedText } from '@/Types/Common';
import { localizedValue } from '@/utils/localizedValue';
import ApplicationJobAnswer from './ApplicationJobAnswer.vue';
import { useRosterSquads } from '@/composables/useRosterSquads';
import { translateCharacterClassName, translatePhantomJobName, translateRaidPositionName } from '@/utils/characterJobTranslations';

const props = defineProps<{ application: QueueApplication }>();
const { t, locale } = useI18n();
const squads = useRosterSquads();
const squadMemberNames = computed(() => {
    const members = squads?.index.value.bySquad.get(props.application.squad_id ?? -1)?.members ?? [];
    const names = members.map(member => member.name || t('groups.activities.management.queue.unknown_applicant'));
    return new Intl.ListFormat(locale.value, { type: 'unit', style: 'long' }).format(names.sort((a, b) => a.localeCompare(b, locale.value)));
});
const page = usePage();
const localizedText = (value: LocalizedText, fallback: string) =>
    localizedValue(value, locale.value, String(page.props.locale?.fallback ?? 'en')) || fallback;
const answerBadgeColor = (source: string | null, value: string) => {
	const normalized = value.trim().toLowerCase();

	if (normalized === 'yes') {
		return 'success';
	}

	if (normalized === 'no') {
		return 'error';
	}

	if (source === 'phantom_jobs') {
		return 'secondary';
	}

	if (source === 'raid_positions' || source === 'static_options') {
		return 'warning';
	}

	return 'neutral';
};

const answerValueLabel = (source: string | null, questionKey: string, value: string): string => {
    if (value === 'Yes') return t('general.yes');
    if (value === 'No') return t('general.no');
	if (source === 'character_classes') {
		return translateCharacterClassName(t, { name: value }, value);
	}

	if (source === 'phantom_jobs') {
		return translatePhantomJobName(t, { name: value }, value);
	}

	if (source === 'raid_positions' || questionKey.toLowerCase().includes('position')) {
		return translateRaidPositionName(t, { name: value }, value);
	}

	return value;
};


const detailedAnswers = computed(() => (props.application?.answers ?? [])
	.filter((answer) => {
		if (answer.display_values.length === 0) {
			return false;
		}

		if (answer.source === 'character_classes' || answer.source === 'phantom_jobs') {
			return false;
		}

		if (answer.source === 'raid_positions' || answer.source === 'static_options') {
			return !answer.question_key.toLowerCase().includes('position');
		}

		return true;
	})
	.map((answer) => ({
		key: answer.question_key,
		label: localizedText(answer.question_label, answer.question_key),
		source: answer.source,
		displayValues: answer.display_values.map((value) => answerValueLabel(answer.source, answer.question_key, value)),
	})));

const classAnswer = computed(() => props.application?.answers.find((answer) => answer.source === 'character_classes') ?? null);
const phantomAnswer = computed(() => props.application?.answers.find((answer) => answer.source === 'phantom_jobs') ?? null);
const positionAnswer = computed(() => props.application?.answers.find((answer) => (
	(answer.source === 'raid_positions' || answer.source === 'static_options')
	&& answer.question_key.toLowerCase().includes('position')
)) ?? null);

</script>

<template>
    <div class="space-y-5 text-sm">
        <ApplicationJobAnswer v-if="classAnswer" source="character_classes"
            :label="localizedText(classAnswer.question_label, classAnswer.question_key)" :items="classAnswer.display_items"
            :complete-roles="classAnswer.complete_roles" :fallback-values="classAnswer.display_values" />
        <ApplicationJobAnswer v-if="phantomAnswer" source="phantom_jobs"
            :label="localizedText(phantomAnswer.question_label, phantomAnswer.question_key)" :items="phantomAnswer.display_items"
            :fallback-values="phantomAnswer.display_values" />
        <dl v-if="application.squad" class="flex flex-wrap gap-x-8 gap-y-3">
            <div class="min-w-0">
                <dt class="mb-1.5 text-xs text-muted">{{ t('groups.activities.management.queue.modal.inspector.squad') }}</dt>
                <dd class="wrap-anywhere">{{ application.squad }}</dd>
            </div>
            <div v-if="squadMemberNames" class="min-w-36 flex-1">
                <dt class="mb-1.5 text-xs text-muted">{{ t('groups.activities.management.queue.modal.inspector.squad_members') }}</dt>
                <dd class="wrap-anywhere">{{ squadMemberNames }}</dd>
            </div>
        </dl>
        <dl class="grid grid-cols-2 gap-x-6 gap-y-5">
            <div v-if="positionAnswer" class="min-w-0">
                <dt class="mb-1.5 text-xs text-muted">{{ localizedText(positionAnswer.question_label, positionAnswer.question_key) }}</dt>
                <dd class="[overflow-wrap:anywhere]">{{ positionAnswer.display_values.map(value => answerValueLabel(positionAnswer.source, positionAnswer.question_key, value)).join(', ') }}</dd>
            </div>
            <div v-for="answer in detailedAnswers" :key="answer.key" class="min-w-0">
                <dt class="mb-1.5 text-xs text-muted [overflow-wrap:anywhere]">{{ answer.label }}</dt>
                <dd class="flex flex-wrap gap-x-2 gap-y-1">
                    <span v-for="value in answer.displayValues" :key="value" class="[overflow-wrap:anywhere]" :class="{ 'text-success': answerBadgeColor(answer.source, value) === 'success' }">{{ value }}</span>
                </dd>
            </div>
        </dl>
        <p v-if="!application.squad && !detailedAnswers.length && !positionAnswer && !classAnswer && !phantomAnswer" class="text-muted">{{ t('groups.activities.management.queue.modal.no_answers') }}</p>
        <section class="space-y-2 border-t border-default pt-4">
            <h3 class="text-xs font-medium text-muted">{{ t('groups.activities.management.queue.modal.inspector.application_note') }}</h3>
            <p class="whitespace-pre-line leading-relaxed text-toned [overflow-wrap:anywhere]">{{ application.notes || t('groups.activities.management.queue.modal.no_notes') }}</p>
        </section>
    </div>
</template>
