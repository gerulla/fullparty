<script setup lang="ts">
import type { ApplicationQuestion } from "@/Types/ActivityApplications";
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import { usePage } from "@inertiajs/vue3";
import { localizedValue } from "@/utils/localizedValue";
import ApplicationClassSelector from "@/components/Groups/Activities/ApplicationClassSelector.vue";
import ApplicationPhantomJobSelector from "@/components/Groups/Activities/ApplicationPhantomJobSelector.vue";
import HolsterPairSelector from '@/components/Groups/Activities/HolsterPairSelector.vue'
import { activityTextLimits } from "@/utils/activityTextLimits";
import { applicationFieldKind } from "@/utils/applicationQuestionLayout";
import { translateRaidPositionName } from "@/utils/characterJobTranslations";

const props = defineProps<{
	question: ApplicationQuestion
	modelValue: unknown
	error?: string
	disabled?: boolean
	favoriteOptionKeys?: string[]
}>();

const emit = defineEmits<{
	'update:modelValue': [value: unknown]
}>();

const { t, locale } = useI18n();
const page = usePage();
const fallbackLocale = computed(() => String(page.props.locale?.fallback ?? 'en'));

const label = computed(() => localizedValue(props.question.label, locale.value, fallbackLocale.value) || props.question.key);
const helpText = computed(() => localizedValue(props.question.help_text ?? null, locale.value, fallbackLocale.value) || undefined);
const showsRequiredIndicator = computed(() => Boolean(props.question.required) && props.question.type !== 'boolean');
const isRaidPositionQuestion = computed(() => props.question.source === 'raid_positions' || props.question.key.includes('raid_position'));

const optionLabel = (option: ApplicationQuestion["options"][number]) => {
	const fallback = localizedValue(option.label, locale.value, fallbackLocale.value) || option.key;

	if (isRaidPositionQuestion.value) {
		return translateRaidPositionName(t, { key: option.key, name: fallback }, fallback);
	}

	return fallback;
};

const optionItems = computed(() => props.question.options
	.filter((option) => option.key !== '')
	.map((option) => ({
		label: optionLabel(option),
		value: option.key,
		avatar: option.meta?.icon_url ? { src: option.meta.icon_url, alt: optionLabel(option) } : undefined,
	})));

const kind = computed(() => applicationFieldKind(props.question));
const horizontal = computed(() => kind.value === 'dropdown' || kind.value === 'boolean');

const singleSelectValue = computed({
	get: () => typeof props.modelValue === 'string' ? props.modelValue : undefined,
	set: (value: string | undefined) => emit('update:modelValue', value ?? ''),
});

const multiSelectValue = computed({
	get: () => Array.isArray(props.modelValue)
		? props.modelValue.filter((value): value is string => typeof value === 'string')
		: [],
	set: (value: string[] | undefined) => emit('update:modelValue', value ?? []),
});

const textValue = computed({
	get: () => typeof props.modelValue === 'string' ? props.modelValue : '',
	set: (value: string | number) => emit('update:modelValue', String(value ?? '')),
});

const textMaxLength = computed(() => {
	if (props.question.type === 'textarea') {
		return activityTextLimits.applicationAnswerTextarea;
	}

	if (props.question.type === 'url') {
		return activityTextLimits.applicationAnswerUrl;
	}

	return activityTextLimits.applicationAnswerText;
});

const numberValue = computed({
	get: () => typeof props.modelValue === 'number'
		? String(props.modelValue)
		: typeof props.modelValue === 'string'
			? props.modelValue
			: '',
	set: (value: string | number) => emit('update:modelValue', String(value ?? '')),
});

const booleanValue = computed({
	get: () => Boolean(props.modelValue),
	set: (value: boolean) => emit('update:modelValue', value),
});
</script>

<template>
	<UFormField
		v-if="question.type === 'holster_pair_list'"
		:label="label"
		:description="helpText"
		:error="error"
		:required="showsRequiredIndicator"
	>
		<HolsterPairSelector
			:model-value="modelValue"
			:options="question.options"
			multiple
			block
			:allow-any="question.accepts_any"
			:disabled="disabled"
			@update:model-value="emit('update:modelValue', $event)"
		/>
	</UFormField>

	<UFormField
		v-else-if="kind !== 'character_classes' && kind !== 'phantom_jobs'"
		:orientation="horizontal ? 'horizontal' : 'vertical'"
		:ui="horizontal ? {
			root: ['items-center gap-x-4', kind === 'dropdown' && 'max-sm:block'],
			wrapper: 'min-w-0 flex-1',
			container: kind === 'dropdown' ? 'w-full min-w-0 max-sm:mt-1 sm:w-[46%] sm:max-w-sm sm:shrink-0' : 'shrink-0',
		} : undefined"
		:label="label"
		:description="helpText"
		:error="error"
		:required="showsRequiredIndicator"
	>
		<UInput
			v-if="question.type === 'text' || question.type === 'url'"
			v-model="textValue"
			size="lg"
			class="w-full"
			:type="question.type === 'url' ? 'url' : 'text'"
			:maxlength="textMaxLength"
			:disabled="disabled"
		/>

		<UTextarea
			v-else-if="question.type === 'textarea'"
			v-model="textValue"
			size="lg"
			class="w-full"
			:rows="5"
			:maxlength="textMaxLength"
			:disabled="disabled"
		/>

		<UInput
			v-else-if="question.type === 'number'"
			v-model="numberValue"
			size="lg"
			class="w-full"
			type="number"
			:min="question.integer_range?.[0]"
			:max="question.integer_range?.[1]"
			:placeholder="question.integer_range?.join('–')"
			:disabled="disabled"
		/>

		<USwitch
			v-else-if="question.type === 'boolean'"
			v-model="booleanValue"
			:disabled="disabled"
		/>

		<USelectMenu
			v-else-if="question.type === 'single_select'"
			v-model="singleSelectValue"
			size="lg"
			class="w-full"
			:items="optionItems"
			value-key="value"
			:disabled="disabled"
		/>

		<USelectMenu
			v-else-if="question.type === 'multi_select'"
			v-model="multiSelectValue"
			size="lg"
			class="w-full"
			multiple
			:items="optionItems"
			value-key="value"
			:disabled="disabled"
		/>

		<UInput
			v-else
			v-model="textValue"
			size="lg"
			class="w-full"
			:maxlength="textMaxLength"
			:disabled="disabled"
		/>
	</UFormField>

	<ApplicationClassSelector
		v-else-if="kind === 'character_classes'"
		:label="label"
		:description="helpText"
		:error="error"
		:required="Boolean(question.required)"
		:options="question.options"
		:model-value="modelValue"
		:multiple="question.type === 'multi_select'"
		:disabled="disabled"
		:favorite-option-keys="favoriteOptionKeys ?? []"
		@update:model-value="emit('update:modelValue', $event)"
	/>

	<ApplicationPhantomJobSelector
		v-else
		:label="label"
		:description="helpText"
		:error="error"
		:required="Boolean(question.required)"
		:options="question.options"
		:model-value="modelValue"
		:multiple="question.type === 'multi_select'"
		:disabled="disabled"
		:favorite-option-keys="favoriteOptionKeys ?? []"
		@update:model-value="emit('update:modelValue', $event)"
	/>
</template>
