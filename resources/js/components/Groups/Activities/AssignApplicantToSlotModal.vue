<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { usePage } from "@inertiajs/vue3";
import { localizedValue } from "@/utils/localizedValue";
import { applicationIncludesChoice, rosterChoiceKeys } from '@/utils/rosterApplicationChoices'
import { displayActivityPartyLabel, displayActivitySlotLabel } from "@/utils/activityPartyLabels";
import type { LocalizedText } from "@/Types/Common";
import type { QueueApplication, QueueFilterField } from "@/Types/ActivityQueue";
import type { ActivityFillInPartyOption, ActivitySlot } from "@/Types/ActivityRoster";
import type { ActivitySlotFieldSelection, HolsterPairValue } from '@/Types/ActivityHolsters'
import HolsterPairSelector from '@/components/Groups/Activities/HolsterPairSelector.vue'
import RosterAssignmentDialog from './RosterAssignmentDialog.vue'
import RosterAssignmentField from './RosterAssignmentField.vue'
import { assignmentOption, assignmentPickerSource, type AssignmentFieldOption } from './rosterAssignmentPicker'
import { availableHolsterPairs, holsterPairKey, isAnyHolsterSelection, normalizeHolsterPairs } from '@/utils/holsterPlanner'
import { translateCharacterClassName, translatePhantomJobName, translateRaidPositionName } from "@/utils/characterJobTranslations";

const props = defineProps<{
	open: boolean
	allowTentativeJobs?: boolean
	slideover?: boolean
	slot: ActivitySlot | null
	application: QueueApplication | null
	slotFieldDefinitions: QueueFilterField[]
	fillInPartyOptions: ActivityFillInPartyOption[]
	numberedSecondaryParties: boolean
	mode?: 'assign' | 'edit'
	isSubmitting?: boolean
}>();

const emit = defineEmits<{
	'update:open': [value: boolean]
	confirm: [payload: {
		applicationId: number
		slotId: number
		fieldValues: Record<string, ActivitySlotFieldSelection>
		ignoreApplicationChoices: boolean
		filledGroupKey?: string | null
	}]
}>();

const { t, locale } = useI18n();
const page = usePage();
const fallbackLocale = computed(() => String(page.props.locale?.fallback ?? 'en'));
const selections = ref<Record<string, ActivitySlotFieldSelection>>({});
const ignoreApplicationChoices = ref(false);
const usesMissingLodestoneFallback = computed(() => ignoreApplicationChoices.value
	&& targetFieldDefinitions.value.some(isMissingLodestoneDataForField));
const selectedFilledGroupKey = ref<string | null>(null);
const ANY_OPTION_KEY = 'any';

type AvailablePhantomJob = NonNullable<QueueApplication['selected_character']>['available_phantom_jobs'][number]

const isOpen = computed({
	get: () => props.open,
	set: (value: boolean) => emit('update:open', value),
});
const modalMode = computed(() => props.mode ?? 'assign');
const character = computed(() => props.application?.selected_character ?? props.application?.applicant_character)
const characterDetails = computed(() => [character.value?.world, character.value?.datacenter, props.application?.user?.name].filter(Boolean).join(' · '))
const modalTitle = computed(() => modalMode.value === 'edit'
	? t('groups.activities.management.queue.edit_slot_fields')
	: t('groups.activities.management.queue.assign_to_roster'));
const submitLabel = computed(() => modalMode.value === 'edit'
	? t('groups.activities.management.queue.save_slot_fields')
	: t('groups.activities.management.queue.assign_to_roster'));
const isFillInSlot = computed(() => Boolean(props.slot?.is_fill_in));

const localizedText = (value: LocalizedText, fallback: string) => (
	localizedValue(value, locale.value, fallbackLocale.value) || fallback
);

const displayedSlotGroupLabel = computed(() => props.slot
	? displayActivityPartyLabel(
		props.slot.group_key,
		localizedText(props.slot.group_label, props.slot.group_key),
		props.numberedSecondaryParties,
		t("groups.activities.overview.board.party_label"),
	)
	: "—");
const displayedSlotLabel = computed(() => props.slot
	? displayActivitySlotLabel(
		props.slot.group_key,
		props.slot.position_in_group,
		localizedText(props.slot.slot_label, props.slot.slot_key),
		props.numberedSecondaryParties,
		t("groups.activities.overview.board.party_label"),
	)
	: "—");
const fillInPartyItems = computed(() => props.fillInPartyOptions.map((option) => ({
	label: displayActivityPartyLabel(
		option.key,
		localizedText(option.label, option.key),
		props.numberedSecondaryParties,
		t("groups.activities.overview.board.party_label"),
	),
	value: option.key,
})));
const hasFilledPartySelection = computed(() => !isFillInSlot.value || Boolean(selectedFilledGroupKey.value));

const optionLabel = (field: QueueFilterField, option: QueueFilterField["options"][number]) => {
	const fallback = localizedText(option.label, option.key);

	if (field.source === 'character_classes') {
		return translateCharacterClassName(t, {
			shorthand: option.meta?.shorthand ?? null,
			name: fallback,
		}, fallback);
	}

	if (field.source === 'phantom_jobs') {
		return translatePhantomJobName(t, { name: fallback }, fallback);
	}

	if (field.source === 'raid_positions' || field.application_key.toLowerCase().includes('position')) {
		return translateRaidPositionName(t, { key: option.key, name: fallback }, fallback);
	}

	return fallback;
};

const isHolsterPairField = (field: QueueFilterField) => field.source === 'bozja_holsters'
	&& field.type === 'holster_pair';

const normalizeHolsterPair = (value: unknown): HolsterPairValue | null => normalizeHolsterPairs(value, false)[0] ?? null;
const allValidHolsterPairs = (field: QueueFilterField): HolsterPairValue[] => availableHolsterPairs(field.options);

const compatibleHolsterPairs = (field: QueueFilterField): HolsterPairValue[] => {
	if (ignoreApplicationChoices.value) {
		return allValidHolsterPairs(field);
	}

	const answer = props.application?.answers.find(entry => entry.question_key === field.application_key);
	if (isAnyHolsterSelection(answer?.raw_value)) return allValidHolsterPairs(field);
	const availableKeys = new Set(allValidHolsterPairs(field).map(holsterPairKey));
	return normalizeHolsterPairs(answer?.raw_value, true).filter(pair => availableKeys.has(holsterPairKey(pair)));
};

const canIgnoreChoicesForField = (field: QueueFilterField) => (
	field.source === 'character_classes'
	|| field.source === 'phantom_jobs'
	|| assignmentPickerSource(field) === 'raid_positions'
	|| isHolsterPairField(field)
);

const isMissingLodestoneDataForField = (field: QueueFilterField) => {
	const character = props.application?.selected_character;
	if (!character) return false;
	if (field.source === 'character_classes') {
		return !(character.has_class_progress_data
			?? character.available_character_classes?.some(job => job.level > 0));
	}
	if (field.source === 'phantom_jobs') {
		return !(character.has_phantom_job_progress_data
			?? character.available_phantom_jobs?.some(job => job.current_level > 0));
	}
	return false;
};

const optionAllowedWhenIgnoringChoices = (
	field: QueueFilterField,
	option: QueueFilterField["options"][number],
	availableClassLevels: Map<string, number>,
	availablePhantomJobs: Map<string, AvailablePhantomJob>,
) => {
	if (isMissingLodestoneDataForField(field)) {
		return option.key !== ANY_OPTION_KEY;
	}

	if (field.source === 'character_classes') {
		return availableClassLevels.has(option.key);
	}

	if (field.source === 'phantom_jobs') {
		return availablePhantomJobs.has(option.key);
	}

	return option.key !== ANY_OPTION_KEY;
};

const targetFieldDefinitions = computed(() => {
	if (!props.slot) {
		return [];
	}

	return props.slot.field_values
		.map((fieldValue) => props.slotFieldDefinitions.find((field) => field.key === fieldValue.field_key))
		.filter((field): field is QueueFilterField => Boolean(field && field.application_key && field.options.length > 0));
});

const compatibleOptionsByField = computed(() => {
	const map: Record<string, AssignmentFieldOption[]> = {};

	for (const field of targetFieldDefinitions.value) {
		if (isHolsterPairField(field)) {
			map[field.key] = [];
			continue;
		}

		const answer = props.application?.answers.find((entry) => entry.question_key === field.application_key);
		const rawValues = rosterChoiceKeys(answer?.raw_value);
		const submittedValueSet = new Set(rawValues);
		const preferredOptionKeys = new Set(
			field.source === 'character_classes'
				? props.application?.selected_character?.preferred_character_class_ids ?? []
				: field.source === 'phantom_jobs'
					? props.application?.selected_character?.preferred_phantom_job_ids ?? []
					: [],
		);
		const availableClassLevels = new Map(
			(props.application?.selected_character?.available_character_classes ?? [])
				.map((entry) => [entry.id, entry.level]),
		);
		const availablePhantomJobs = new Map(
			(props.application?.selected_character?.available_phantom_jobs ?? [])
				.map((entry) => [entry.id, entry]),
		);
		const ignoresChoicesForField = ignoreApplicationChoices.value && canIgnoreChoicesForField(field);
		const usesFieldFallback = ignoresChoicesForField && isMissingLodestoneDataForField(field);
		const compatibleOptions = ignoresChoicesForField
			? field.options.filter(option => optionAllowedWhenIgnoringChoices(field, option, availableClassLevels, availablePhantomJobs))
			: field.options.filter(option => option.key !== ANY_OPTION_KEY && applicationIncludesChoice(rawValues, option.key));

		map[field.key] = compatibleOptions
			.map((option) => {
				let label = optionLabel(field, option);

				if (ignoresChoicesForField && !usesFieldFallback && field.source === 'character_classes') {
					label = `${label} - ${t('groups.activities.management.queue.character_level', {
						level: availableClassLevels.get(option.key),
					})}`;
				}

				if (ignoresChoicesForField && !usesFieldFallback && field.source === 'phantom_jobs') {
					const progress = availablePhantomJobs.get(option.key);
					label = `${label} - ${progress?.is_maxed
						? t('groups.activities.management.queue.phantom_job_mastered')
						: t('groups.activities.management.queue.phantom_job_level', { level: progress?.current_level })}`;
				}

				return {
					...assignmentOption(field, option, label),
					isFavorite: !usesFieldFallback && submittedValueSet.has(option.key) && preferredOptionKeys.has(option.key),
				};
			});
	}

	return map;
});

const hasCompatibleOptions = computed(() => targetFieldDefinitions.value.every((field) => {
	if (isHolsterPairField(field)) {
		return compatibleHolsterPairs(field).length > 0;
	}

	return (compatibleOptionsByField.value[field.key] ?? []).length > 0;
}));

const canSubmit = computed(() => {
	if (!props.slot || !props.application?.selected_character || !hasCompatibleOptions.value || !hasFilledPartySelection.value) {
		return false;
	}

	return targetFieldDefinitions.value.every((field) => {
		const selectedValue = selections.value[field.key];

		if (isHolsterPairField(field)) {
			return normalizeHolsterPair(selectedValue) !== null;
		}

		if (Array.isArray(selectedValue)) {
			return selectedValue.length > 0;
		}

		return Boolean(selectedValue);
	});
});

const normalizeCurrentSlotValue = (
	currentSlotValue: unknown,
	compatibleOptions: AssignmentFieldOption[],
): string | string[] => {
	const keys = rosterChoiceKeys(currentSlotValue).filter(key => compatibleOptions.some(option => option.value === key));
	return Array.isArray(currentSlotValue) ? keys : keys[0] ?? '';
};

// Derive the initial switch from the saved assignment so it also survives reloads and moderator handoffs.
watch(() => props.open, open => {
	if (!open) return;
	ignoreApplicationChoices.value = Boolean(props.slideover && modalMode.value === 'edit' && props.slot?.assignment_source === 'application'
		&& targetFieldDefinitions.value.some(field => {
			if (!['character_classes', 'raid_positions', 'phantom_jobs'].includes(assignmentPickerSource(field) ?? '')) return false;
			const answer = props.application?.answers.find(entry => entry.question_key === field.application_key);
			const choices = rosterChoiceKeys(answer?.raw_value);
			const saved = props.slot?.field_values.find(entry => entry.field_key === field.key);
			const keys = saved?.tentative_phantom_jobs?.map(job => String(job.id)) ?? rosterChoiceKeys(saved?.value);
			return keys.some(key => !applicationIncludesChoice(choices, key));
		}));
}, { immediate: true });

watch(
	() => [props.open, props.slot?.id, props.application?.id, ignoreApplicationChoices.value] as const,
	() => {
		if (!props.open) {
			return;
		}

		if (!props.slot || !props.application) {
			selections.value = {};
			return;
		}

		const defaults: Record<string, ActivitySlotFieldSelection> = {};

		for (const field of targetFieldDefinitions.value) {
			if (isHolsterPairField(field)) {
				const compatiblePairs = compatibleHolsterPairs(field);
				if (compatiblePairs.length === 0) {
					continue;
				}

				const compatiblePairKeys = new Set(compatiblePairs.map(holsterPairKey));
				const currentPair = normalizeHolsterPair(
					props.slot.field_values.find(fieldValue => fieldValue.field_key === field.key)?.value,
				);

				defaults[field.key] = currentPair && compatiblePairKeys.has(holsterPairKey(currentPair))
					? currentPair
					: compatiblePairs[0]!;
				continue;
			}

			const compatibleOptions = compatibleOptionsByField.value[field.key] ?? [];

			if (compatibleOptions.length === 0) {
				continue;
			}

			const savedField = props.slot.field_values.find(fieldValue => fieldValue.field_key === field.key)
            if (props.allowTentativeJobs && savedField?.tentative_phantom_jobs?.length
                && modalMode.value === 'edit' && props.slot.assigned_character_id === props.application.selected_character?.id) {
                const keys = savedField.tentative_phantom_jobs.map(job => String(job.id))
                defaults[field.key] = keys.filter(key => compatibleOptions.some(option => option.value === key))
                continue
            }
            const currentSlotValue = savedField?.value;
			const normalizedCurrentValue = normalizeCurrentSlotValue(currentSlotValue, compatibleOptions);

			if (field.type === 'multi_select') {
				defaults[field.key] = normalizedCurrentValue.length > 0
					? normalizedCurrentValue
					: compatibleOptions.map((option) => option.value);
				continue;
			}

			defaults[field.key] = typeof normalizedCurrentValue === 'string' && normalizedCurrentValue
				? normalizedCurrentValue
				: compatibleOptions[0].value;
		}

		selections.value = defaults;
	},
	{ immediate: true },
);

watch(
	() => [props.open, props.slot?.id, props.fillInPartyOptions.length] as const,
	() => {
		if (!props.open || !props.slot?.is_fill_in) {
			selectedFilledGroupKey.value = null;
			return;
		}

		selectedFilledGroupKey.value = props.slot.filled_group_key ?? props.fillInPartyOptions[0]?.key ?? null;
	},
	{ immediate: true },
);

const updateFieldSelection = (fieldKey: string, value: ActivitySlotFieldSelection | undefined) => {
	selections.value = {
		...selections.value,
		[fieldKey]: value ?? '',
	};
};

const updateSelectedFilledGroupKey = (value: string | string[] | undefined) => {
	if (Array.isArray(value)) return
	selectedFilledGroupKey.value = value === null || value === undefined || value === ''
		? null
		: String(value);
};

const submit = () => {
	if (!props.slot || !props.application || !canSubmit.value) {
		return;
	}

	emit('confirm', {
		applicationId: props.application.id,
		slotId: props.slot.id,
		fieldValues: selections.value,
		ignoreApplicationChoices: ignoreApplicationChoices.value,
		filledGroupKey: isFillInSlot.value ? selectedFilledGroupKey.value : null,
	});
};
</script>

<template>
    <RosterAssignmentDialog v-model:open="isOpen" :slideover="slideover"
        :title="slideover && modalMode === 'edit' ? t('groups.activities.management.assignment_sheet.edit') : modalTitle"
        :group-label="displayedSlotGroupLabel" :slot-label="displayedSlotLabel" :position="slot?.position_in_group"
        :person-label="t('groups.activities.management.queue.modal.applicant')" :name="character?.name || application?.user?.name || '—'"
        :avatar="character?.avatar_url ?? application?.user?.avatar_url" :details="characterDetails"
        :legacy-details="application?.selected_character?.world || application?.user?.name || '—'" locked
        :editing="modalMode === 'edit'" :can-submit="canSubmit" :submitting="isSubmitting"
        :submit-label="slideover && modalMode === 'edit' ? t('groups.activities.management.assignment_sheet.save') : submitLabel" @confirm="submit">
        <template v-if="slideover && modalMode === 'edit' && slot?.assigned_character" #identityNote>
            {{ t('groups.activities.management.queue.assignment_update_keeps_character', { character: slot.assigned_character.name }) }}
        </template>
        <template #preferences>
            <div class="space-y-3">
                <div class="flex items-start gap-3" :class="slideover ? 'py-1' : 'border-b border-default pb-4'">
                    <UIcon v-if="slideover" name="i-lucide-sliders-horizontal" class="mt-1 size-5 shrink-0 text-muted" />
                    <USwitch v-model="ignoreApplicationChoices" :disabled="isSubmitting"
                        :label="t('groups.activities.management.queue.ignore_application_choices')"
                        :description="slideover ? t('groups.activities.management.assignment_sheet.override_hint') : undefined"
                        :ui="{ root: 'min-w-0 flex-1 flex-row-reverse justify-between gap-4', wrapper: 'ms-0 me-auto',
                            label: 'text-base font-medium text-highlighted', description: 'mt-1 text-sm leading-5 text-toned' }" />
                </div>
                <UAlert v-if="ignoreApplicationChoices" color="warning" variant="soft" icon="i-lucide-triangle-alert" :class="{ 'rounded-xl': slideover }"
                    :title="t('groups.activities.management.queue.ignore_application_choices_warning_title')"
                    :description="t('groups.activities.management.queue.ignore_application_choices_warning')" />
                <UAlert v-if="usesMissingLodestoneFallback" color="error" variant="soft" icon="i-lucide-triangle-alert" :class="{ 'rounded-xl': slideover }"
                    :title="t('groups.activities.management.queue.missing_lodestone_data_warning_title')"
                    :description="t('groups.activities.management.queue.missing_lodestone_data_warning')" />
            </div>
        </template>

        <RosterAssignmentField v-if="isFillInSlot" :slideover="slideover" source="party"
            :label="t('groups.activities.management.roster.fill_ins.filled_party')" :model-value="selectedFilledGroupKey ?? ''"
            :items="fillInPartyItems" :disabled="isSubmitting" @update:model-value="updateSelectedFilledGroupKey" />

        <UAlert v-if="slot?.assigned_character && (!slideover || modalMode !== 'edit')" color="warning" variant="soft"
            :icon="modalMode === 'edit' ? 'i-lucide-info' : 'i-lucide-triangle-alert'" :class="{ 'rounded-xl': slideover }"
            :title="modalTitle"
            :description="modalMode === 'edit'
                ? t('groups.activities.management.queue.assignment_update_keeps_character', { character: slot.assigned_character.name })
                : t('groups.activities.management.queue.assignment_replace_character', { character: slot.assigned_character.name })" />
        <UAlert v-if="!application?.selected_character" color="error" variant="soft" icon="i-lucide-circle-alert" :class="{ 'rounded-xl': slideover }"
            :title="t('general.error')" :description="t('groups.activities.management.queue.no_selected_character')" />
        <UAlert v-else-if="!hasCompatibleOptions" color="error" variant="soft" icon="i-lucide-circle-alert" :class="{ 'rounded-xl': slideover }"
            :title="t('general.error')" :description="t('groups.activities.management.queue.incompatible_slot_answers')" />
        <div v-else-if="targetFieldDefinitions.length" :class="slideover ? 'divide-y divide-default border-y border-default' : 'space-y-4'">
            <RosterAssignmentField v-for="field in targetFieldDefinitions" :key="field.key" :slideover="slideover"
                :allow-tentative="allowTentativeJobs && field.source === 'phantom_jobs' && field.type === 'single_select'"
                :label="localizedText(field.label, field.key)" :source="assignmentPickerSource(field)"
                :items="compatibleOptionsByField[field.key]" :model-value="selections[field.key]" :multiple="field.type === 'multi_select'" :disabled="isSubmitting"
                @update:model-value="value => updateFieldSelection(field.key, value)">
                <template v-if="isHolsterPairField(field)" #default>
                    <HolsterPairSelector :model-value="selections[field.key]" :options="field.options" :allowed-pairs="compatibleHolsterPairs(field)"
                        :row-label="slideover ? localizedText(field.label, field.key) : undefined"
                        :disabled="isSubmitting" @update:model-value="value => updateFieldSelection(field.key, value)" />
                </template>
            </RosterAssignmentField>
        </div>
    </RosterAssignmentDialog>
</template>
