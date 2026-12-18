<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { usePage } from "@inertiajs/vue3";
import { localizedValue } from "@/utils/localizedValue";
import { displayActivityPartyLabel, displayActivitySlotLabel } from "@/utils/activityPartyLabels";
import type { LocalizedText } from "@/Types/Common";
import type { ManualAssignmentOption, QueueFilterField } from "@/Types/ActivityQueue";
import { route } from "ziggy-js";
import { useManualAssignmentCharacters } from "@/composables/useManualAssignmentCharacters";
import type { ActivityFillInPartyOption, ActivitySlot } from "@/Types/ActivityRoster";
import type { ActivitySlotFieldSelection, HolsterPairValue } from "@/Types/ActivityHolsters";
import HolsterPairSelector from "@/components/Groups/Activities/HolsterPairSelector.vue";
import RosterAssignmentDialog from './RosterAssignmentDialog.vue'
import RosterAssignmentField from './RosterAssignmentField.vue'
import { assignmentFieldLabel, assignmentOption, assignmentOptionLabel, assignmentPickerSource, type AssignmentFieldOption } from './rosterAssignmentPicker'
import { availableHolsterPairs, holsterPairKey } from '@/utils/holsterPlanner';

const props = defineProps<{
	open: boolean
	allowTentativeJobs?: boolean
	slideover?: boolean
	slot: ActivitySlot | null
	groupSlug: string
	activityId: number
	sourceSlotId?: number | null
	slotFieldDefinitions: QueueFilterField[]
	fillInPartyOptions: ActivityFillInPartyOption[]
	numberedSecondaryParties: boolean
	isSubmitting?: boolean
	initialCharacterId?: number | null
	lockCharacter?: boolean
}>()

const emit = defineEmits<{
	"update:open": [value: boolean]
	confirm: [payload: { characterId: number, slotId: number, fieldValues: Record<string, ActivitySlotFieldSelection>, filledGroupKey?: string | null, sourceSlotId?: number | null }]
}>()

const { t, locale } = useI18n()
const page = usePage()
const fallbackLocale = computed(() => String(page.props.locale?.fallback ?? "en"))
const optionsUrl = computed(() => props.open && props.slot
    ? route('groups.dashboard.activities.slot-manual-assignment-options.show', {
        group: props.groupSlug,
        activity: props.activityId,
        slot: props.slot.id,
        source_slot_id: props.sourceSlotId ?? undefined,
    })
    : null)
const { search, query, characters, selectedCharacter, loading, failed, hasMore, load } = useManualAssignmentCharacters(
    () => optionsUrl.value,
    () => props.initialCharacterId,
)
const selectedCharacterId = computed(() => selectedCharacter.value?.id ?? null)
const initialLoading = computed(() => !query.value && loading.value)
const initialFailed = computed(() => !query.value && failed.value)
const selections = ref<Record<string, ActivitySlotFieldSelection>>({})
const selectedFilledGroupKey = ref<string | null>(null)

const isOpen = computed({
	get: () => props.open,
	set: (value: boolean) => emit("update:open", value),
})

const localizedTextValue = (value: LocalizedText, fallback: string) => (
	localizedValue(value, locale.value, fallbackLocale.value) || fallback
)

const isFillInSlot = computed(() => Boolean(props.slot?.is_fill_in))
const displayedSlotGroupLabel = computed(() => props.slot
	? displayActivityPartyLabel(
		props.slot.group_key,
		localizedTextValue(props.slot.group_label, props.slot.group_key),
		props.numberedSecondaryParties,
		t("groups.activities.overview.board.party_label"),
	)
	: "—")
const displayedSlotLabel = computed(() => props.slot
	? displayActivitySlotLabel(
		props.slot.group_key,
		props.slot.position_in_group,
		localizedTextValue(props.slot.slot_label, props.slot.slot_key),
		props.numberedSecondaryParties,
		t("groups.activities.overview.board.party_label"),
	)
	: "—")
const fillInPartyItems = computed(() => props.fillInPartyOptions.map((option) => ({
	label: displayActivityPartyLabel(
		option.key,
		localizedTextValue(option.label, option.key),
		props.numberedSecondaryParties,
		t("groups.activities.overview.board.party_label"),
	),
	value: option.key,
})))
const hasFilledPartySelection = computed(() => !isFillInSlot.value || Boolean(selectedFilledGroupKey.value))

const characterLabel = (character: ManualAssignmentOption) => (
    `${character.name}${character.world ? ` (${character.world})` : ""}${character.user_name ? ` - ${character.user_name}` : ""}`
)
const characterItems = computed(() => characters.value.map((character) => ({
    label: characterLabel(character),
    value: character.id,
    avatar: props.slideover ? { src: character.avatar_url || undefined, alt: character.name } : undefined,
})))
const characterName = computed(() => selectedCharacter.value?.name || t('groups.activities.management.roster.empty_slot'))
const characterDetails = computed(() => [selectedCharacter.value?.world, selectedCharacter.value?.datacenter, selectedCharacter.value?.user_name].filter(Boolean).join(' · '))

const targetFieldDefinitions = computed(() => {
	if (!props.slot || props.slot.is_bench) {
		return []
	}

	return props.slot.field_values
		.map((fieldValue) => props.slotFieldDefinitions.find((field) => field.key === fieldValue.field_key))
		.filter((field): field is QueueFilterField => Boolean(field && field.options.length > 0))
})

const compatibleOptionsByField = computed(() => {
	const map: Record<string, AssignmentFieldOption[]> = {}

	for (const field of targetFieldDefinitions.value) {
		if (field.type === "holster_pair") {
			continue
		}

        map[field.key] = field.options.map(option => {
            const label = assignmentOptionLabel(t, field, option, localizedTextValue(option.label, option.key))
            return assignmentOption(field, option, label)
        })
	}

	return map
})

const firstAvailableHolsterPair = (field: QueueFilterField): HolsterPairValue | null => availableHolsterPairs(field.options)[0] ?? null

const hasCompatibleOptions = computed(() => targetFieldDefinitions.value.every((field) => (
	field.type === "holster_pair"
		? firstAvailableHolsterPair(field) !== null
		: (compatibleOptionsByField.value[field.key] ?? []).length > 0
)))

const canSubmit = computed(() => {
	if (!props.slot || !selectedCharacter.value || !hasCompatibleOptions.value || !hasFilledPartySelection.value) {
		return false
	}

	return targetFieldDefinitions.value.every((field) => {
		const selectedValue = selections.value[field.key]
		if (field.type === "holster_pair") {
			const pair = selectedValue as HolsterPairValue | undefined

			return Boolean(pair && availableHolsterPairs(field.options).some(value => holsterPairKey(value) === holsterPairKey(pair)))
		}

		if (Array.isArray(selectedValue)) {
			return selectedValue.length > 0
		}

		return Boolean(selectedValue)
	})
})

const normalizeCurrentSlotValue = (
	currentSlotValue: unknown,
	compatibleOptions: Array<{ label: string, value: string }>,
): string | string[] => {
	if (Array.isArray(currentSlotValue)) {
		return currentSlotValue
			.map((entry) => {
				if (typeof entry === "object" && entry !== null) {
					const record = entry as Record<string, unknown>

					if (record.id !== undefined && record.id !== null) {
						return String(record.id)
					}

					if (record.key !== undefined && record.key !== null) {
						return String(record.key)
					}
				}

				return String(entry)
			})
			.filter((value) => value !== "" && compatibleOptions.some((option) => option.value === value))
	}

	if (typeof currentSlotValue === "object" && currentSlotValue !== null) {
		const record = currentSlotValue as Record<string, unknown>

		if (record.id !== undefined && record.id !== null) {
			const normalizedId = String(record.id)

			if (compatibleOptions.some((option) => option.value === normalizedId)) {
				return normalizedId
			}
		}

		if (record.key !== undefined && record.key !== null) {
			const normalizedKey = String(record.key)

			if (compatibleOptions.some((option) => option.value === normalizedKey)) {
				return normalizedKey
			}
		}
	}

	return ""
}

watch(
	() => [props.open, props.slot?.id, props.fillInPartyOptions.length] as const,
	() => {
		if (!props.open || !props.slot?.is_fill_in) {
			selectedFilledGroupKey.value = null
			return
		}

		selectedFilledGroupKey.value = props.slot.filled_group_key ?? props.fillInPartyOptions[0]?.key ?? null
	},
	{ immediate: true },
)

watch(
	() => [props.open, selectedCharacterId.value, props.slot?.id] as const,
	() => {
		if (!props.open) {
			return
		}

		if (!props.slot || !selectedCharacter.value) {
			selections.value = {}
			return
		}

		const defaults: Record<string, ActivitySlotFieldSelection> = {}

		for (const field of targetFieldDefinitions.value) {
			if (field.type === "holster_pair") {
				const currentValue = props.slot.field_values.find((fieldValue) => fieldValue.field_key === field.key)?.value
				const pair = currentValue && typeof currentValue === "object" && !Array.isArray(currentValue)
					? currentValue as Record<string, unknown>
					: null
				const currentPair = {
					prepop_id: pair?.prepop_id == null ? "" : String(pair.prepop_id),
					refill_id: pair?.refill_id == null ? "" : String(pair.refill_id),
				}
				defaults[field.key] = availableHolsterPairs(field.options).some(value => holsterPairKey(value) === holsterPairKey(currentPair))
					? currentPair
					: firstAvailableHolsterPair(field) ?? currentPair
				continue
			}

			const compatibleOptions = compatibleOptionsByField.value[field.key] ?? []

			if (compatibleOptions.length === 0) {
				continue
			}

			const savedField = props.slot.field_values.find(fieldValue => fieldValue.field_key === field.key)
            if (props.allowTentativeJobs && savedField?.tentative_phantom_jobs?.length
                && props.slot.assigned_character_id === selectedCharacterId.value) {
                const keys = savedField.tentative_phantom_jobs.map(job => String(job.id))
                defaults[field.key] = keys.filter(key => compatibleOptions.some(option => option.value === key))
                continue
            }
            const currentSlotValue = savedField?.value
			const normalizedCurrentValue = normalizeCurrentSlotValue(currentSlotValue, compatibleOptions)

			if (field.type === "multi_select") {
				defaults[field.key] = Array.isArray(normalizedCurrentValue) && normalizedCurrentValue.length > 0
					? normalizedCurrentValue
					: compatibleOptions.map((option) => option.value)
				continue
			}

			defaults[field.key] = typeof normalizedCurrentValue === "string" && normalizedCurrentValue
				? normalizedCurrentValue
				: compatibleOptions[0].value
		}

		selections.value = defaults
	},
	{ immediate: true },
)

const updateFieldSelection = (fieldKey: string, value: ActivitySlotFieldSelection | undefined) => {
	selections.value = {
		...selections.value,
		[fieldKey]: value ?? "",
	}
}

const updateSelectedCharacter = (value: string | number | null | undefined) => {
    selectedCharacter.value = characters.value.find(character => character.id === Number(value)) ?? null
}

const updateSelectedFilledGroupKey = (value: string | string[] | undefined) => {
	if (Array.isArray(value)) return
	selectedFilledGroupKey.value = value === null || value === undefined || value === ""
		? null
		: String(value)
}

const submit = () => {
	if (!props.slot || !selectedCharacter.value || !canSubmit.value) {
		return
	}

	emit("confirm", {
		characterId: selectedCharacter.value.id,
		slotId: props.slot.id,
		fieldValues: selections.value,
		filledGroupKey: isFillInSlot.value ? selectedFilledGroupKey.value : null,
	})
}
</script>

<template>
    <RosterAssignmentDialog v-model:open="isOpen" :slideover="slideover"
        :title="t(slideover && lockCharacter ? 'groups.activities.management.assignment_sheet.edit' : 'groups.activities.management.manual_assignment.title')"
        :group-label="displayedSlotGroupLabel" :slot-label="displayedSlotLabel" :position="slot?.position_in_group"
        :person-label="t('groups.activities.management.manual_assignment.member_character')" :name="characterName"
        :avatar="selectedCharacter?.avatar_url" :details="characterDetails" :legacy-details="selectedCharacter?.user_name || '—'"
        :locked="lockCharacter && !initialLoading && !initialFailed" :editing="slideover && lockCharacter" :can-submit="canSubmit" :submitting="isSubmitting"
        :submit-label="t(slideover && lockCharacter ? 'groups.activities.management.assignment_sheet.save' : 'groups.activities.management.manual_assignment.confirm')"
        @confirm="submit">
        <template v-if="slideover && lockCharacter" #identityNote>
            {{ t('groups.activities.management.manual_assignment.editing_assignment_body') }}
        </template>
        <template #picker>
            <USkeleton v-if="initialLoading" class="w-full" :class="slideover ? 'h-20 rounded-xl' : 'h-10'" />
            <UAlert v-else-if="initialFailed" color="error" variant="soft" icon="i-lucide-circle-alert"
                :title="t('groups.activities.management.messages.load_manual_assignment_failed')"
                :actions="[{ label: t('groups.activities.management.messages.retry'), onClick: load }]" />
            <UFormField v-else :label="t('groups.activities.management.manual_assignment.member_character')"
                :ui="slideover ? { label: 'sr-only', container: 'mt-0' } : undefined">
                <USelectMenu v-model:search-term="search" :model-value="selectedCharacterId" :items="characterItems"
                    value-key="value" label-key="label" ignore-filter :loading="loading"
                    :search-input="{ placeholder: t('navigation.topbar.global_search.min_chars'), maxlength: 100 }"
                    size="lg" class="w-full" :disabled="lockCharacter || !!sourceSlotId || isSubmitting"
                    :aria-label="t('groups.activities.management.manual_assignment.member_character')"
                    :placeholder="selectedCharacter ? characterLabel(selectedCharacter) : t('groups.activities.management.manual_assignment.select_character')"
                    :ui="slideover ? { base: 'rounded-xl bg-elevated/60 p-4 pe-10 text-start', content: 'rounded-xl shadow-xl', trailing: 'pe-3' } : undefined"
                    @update:model-value="updateSelectedCharacter">
                    <template v-if="slideover" #default>
                        <UUser v-if="selectedCharacter" :name="characterName" :description="characterDetails"
                            :avatar="{ src: selectedCharacter.avatar_url || undefined, alt: characterName }"
                            size="xl" :ui="{ name: 'text-lg font-semibold leading-tight', description: 'mt-1 text-sm text-toned' }" />
                        <span v-else class="flex items-center gap-3">
                            <span class="grid size-11 shrink-0 place-items-center rounded-full bg-accented/60">
                                <UIcon name="i-lucide-user-round-search" class="size-5 text-muted" />
                            </span>
                            <span>
                                <span class="block text-base font-semibold text-highlighted">{{ t('groups.activities.management.manual_assignment.member_character') }}</span>
                                <span class="block text-sm text-toned">{{ t('groups.activities.management.manual_assignment.select_character') }}</span>
                            </span>
                        </span>
                    </template>
                    <template #empty>
                        {{ t(loading ? 'general.loading' : failed ? 'party_finder.picker.failed' : query ? 'party_finder.picker.empty' : 'navigation.topbar.global_search.min_chars') }}
                    </template>
                    <template #content-bottom>
                        <UButton v-if="failed || hasMore" variant="ghost" color="neutral" class="justify-center"
                            :loading="loading" :label="t(failed ? 'groups.activities.management.messages.retry' : 'party_finder.picker.more')"
                            @click="load" />
                    </template>
                </USelectMenu>
            </UFormField>
        </template>

        <RosterAssignmentField v-if="isFillInSlot" :slideover="slideover" source="party"
            :label="t('groups.activities.management.roster.fill_ins.filled_party')" :model-value="selectedFilledGroupKey ?? ''"
            :items="fillInPartyItems" :disabled="isSubmitting" @update:model-value="updateSelectedFilledGroupKey" />

        <UAlert v-if="slot?.assigned_character_id && slot.assignment_source === 'manual' && !(slideover && lockCharacter)" :class="{ 'rounded-xl': slideover }"
            :color="slideover ? 'info' : 'warning'" variant="soft" icon="i-lucide-info"
            :title="t('groups.activities.management.manual_assignment.editing_assignment_title')"
            :description="t('groups.activities.management.manual_assignment.editing_assignment_body')" />
        <UAlert v-if="!selectedCharacter && !initialLoading && !initialFailed" color="warning" variant="soft" icon="i-lucide-info" :class="{ 'rounded-xl': slideover }"
            :title="t('groups.activities.management.messages.warning_title')"
            :description="t('groups.activities.management.manual_assignment.select_character_warning')" />
        <UAlert v-else-if="selectedCharacter && !hasCompatibleOptions" color="error" variant="soft" icon="i-lucide-circle-alert" :class="{ 'rounded-xl': slideover }"
            :title="t('general.error')" :description="t('groups.activities.management.manual_assignment.incompatible_fields')" />
        <div v-else-if="selectedCharacter && targetFieldDefinitions.length" :class="slideover ? 'divide-y divide-default border-y border-default' : 'space-y-4'">
            <RosterAssignmentField v-for="field in targetFieldDefinitions" :key="field.key" :slideover="slideover"
                :allow-tentative="allowTentativeJobs && field.source === 'phantom_jobs' && field.type === 'single_select'"
                :label="assignmentFieldLabel(t, field, localizedTextValue(field.label, field.key))"
                :source="assignmentPickerSource(field)" :items="compatibleOptionsByField[field.key]"
                :model-value="selections[field.key]" :multiple="field.type === 'multi_select'" :disabled="isSubmitting"
                @update:model-value="value => updateFieldSelection(field.key, value)">
                <template v-if="field.type === 'holster_pair'" #default="{ rowLabel }">
                    <HolsterPairSelector :model-value="selections[field.key]" :options="field.options" :disabled="isSubmitting"
                        :row-label="rowLabel"
                        @update:model-value="value => updateFieldSelection(field.key, value)" />
                </template>
            </RosterAssignmentField>
        </div>
    </RosterAssignmentDialog>
</template>
