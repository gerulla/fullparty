<script setup lang="ts">
import { getRunParticipationColor } from "@/utils/runParticipationMeta"
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import { usePage } from "@inertiajs/vue3";
import RosterSlotFrame from "./RosterSlotFrame.vue";
import RosterSlotCharacter from "./RosterSlotCharacter.vue";
import RosterSlotShine from "@/components/Groups/Activities/RosterSlotShine.vue";
import AssignedHolsterTrigger from "./AssignedHolsterTrigger.vue";
import { runOverviewSlotTone } from "@/utils/runOverviewSlotTone";
import type { RosterCompositionTone } from "@/Types/ActivityRoster";
import { localizedValue } from "@/utils/localizedValue";
import { specialistDesignationMarkers } from "@/utils/specialistDesignations";
import type { AllianceProgressStatus } from "@/Types/AllianceProgress";
import type { ActivitySlot } from "@/Types/ActivityRoster";
import { useRunOverviewSlotFields } from "@/composables/useRunOverviewSlotFields";
import type { LocalizedText } from "@/Types/Common";

type SlotMarker = {
	key: string
	label: string
	icon: string
	wrapperClass: string
	iconClass: string
	rotationClass: string
}

const props = defineProps<{
	slot: ActivitySlot
	roleHighlights: boolean
	compositionTone?: RosterCompositionTone
	progressStatus?: AllianceProgressStatus | null
}>();

const { t, locale } = useI18n();
const page = usePage();
const fallbackLocale = computed(() => String(page.props.locale?.fallback ?? "en"));
const viewerUserId = computed<number | null>(() => {
	const userId = page.props.auth?.user?.id;

	return typeof userId === "number" ? userId : null;
});

const localizedText = (value: LocalizedText, fallback: string) => (
	localizedValue(value, locale.value, fallbackLocale.value) || fallback
);

const slotLabel = computed(() => localizedText(props.slot.slot_label, props.slot.slot_key));
const isViewerAssignedCharacter = computed(() => (
	props.slot.assigned_character !== null
	&& viewerUserId.value !== null
	&& props.slot.assigned_character.user_id === viewerUserId.value
));

const {
	visibleFieldEntries, iconFieldEntries, benchApplicationFieldGroups, showsBenchApplicationRows, showsInlineSlotIcons,
} = useRunOverviewSlotFields(() => props.slot);

const attendanceBadge = computed(() => {
	if (props.slot.attendance_status === "checked_in") {
		return {
			color: getRunParticipationColor("checked_in"),
			label: t("groups.activities.management.roster.checked_in"),
		};
	}

	if (props.slot.attendance_status === "late") {
		return {
			color: getRunParticipationColor("late"),
			label: t("groups.activities.management.roster.late"),
		};
	}

	if (props.slot.assigned_character_id !== null) {
		return {
			color: getRunParticipationColor("assigned"),
			label: t("groups.activities.management.roster.assigned"),
		};
	}

	return {
		color: "neutral" as const,
		label: t("groups.activities.management.roster.open"),
	};
});

const slotToneClass = computed(() => runOverviewSlotTone(props));

const slotFrameClass = computed(() => (
	props.slot.is_fill_in || showsBenchApplicationRows.value
	|| (props.slot.assigned_character !== null && visibleFieldEntries.value.length > 0)
		? "min-h-18 py-2.5"
		: "min-h-18 py-2"
));

const designationMarkers = computed(() => {
	const markers: SlotMarker[] = [];
	markers.push(...specialistDesignationMarkers(props.slot, isViewerAssignedCharacter.value).map(marker => ({ ...marker, label: t(marker.labelKey) })));

	if (props.slot.is_raid_leader) {
		markers.push({
			key: "raid-leader",
			label: t("groups.activities.management.roster.marker_tooltips.party_lead"),
			icon: "i-lucide-crown",
			wrapperClass: "-left-2 -top-2 bg-amber-400 text-amber-950 ring-amber-200/80",
			iconClass: "text-amber-400 drop-shadow-[0_4px_10px_rgba(251,191,36,0.85)]",
			rotationClass: "-rotate-35",
		});
	} else if (props.slot.is_host) {
		markers.push({
			key: "host",
			label: t("groups.activities.management.roster.marker_tooltips.host"),
			icon: "i-lucide-swords",
			wrapperClass: "-left-2 -top-2 bg-sky-500 text-sky-50 ring-sky-300/70",
			iconClass: "text-sky-500 drop-shadow-[0_4px_10px_rgba(14,165,233,0.85)]",
			rotationClass: "-rotate-35",
		});
	}

	if (isViewerAssignedCharacter.value) {
		markers.push({
			key: "self",
			label: t("groups.activities.management.roster.marker_tooltips.self"),
			icon: "i-mingcute-badge-line",
			wrapperClass: "-right-2 -top-2 bg-primary text-inverted ring-primary/60",
			iconClass: "text-primary drop-shadow-[0_4px_10px_rgba(168,85,247,0.85)]",
			rotationClass: "rotate-35",
		});
	}

	return markers;
});
</script>

<template>
	<RosterSlotFrame
		class="px-3"
		:class="[slotToneClass, slotFrameClass]"
		:title="compositionTone ? t(`groups.activities.overview.board.composition.${compositionTone}`) : progressStatus ? t(`groups.activities.overview.board.progression.${progressStatus}`) : undefined"
	>
		<RosterSlotShine v-if="isViewerAssignedCharacter" />
		<UTooltip
			v-for="marker in designationMarkers"
			:key="marker.key"
			:text="marker.label"
		>
			<div
				class="pointer-events-auto absolute z-20 mx-2 flex h-8 w-8 items-center justify-center bg-transparent shadow-lg"
				:class="marker.wrapperClass"
				:aria-label="marker.label"
				:title="marker.label"
			>
				<UIcon
					:name="marker.icon"
					class="h-8 w-8"
					:class="[marker.iconClass, marker.rotationClass]"
				/>
			</div>
		</UTooltip>

		<div class="flex h-full min-h-0 justify-center flex-col gap-1.5 overflow-hidden">
			<p v-if="slot.is_fill_in" class="text-xs text-muted">{{ slotLabel }}</p>
<!--			<div class="flex items-start justify-between gap-2">-->
<!--				<div class="min-w-0">-->
<!--					<p class="truncate text-[10px] uppercase tracking-[0.2em] text-muted">-->
<!--						{{ slotLabel }}-->
<!--					</p>-->
<!--				</div>-->

<!--				<div class="flex shrink-0 items-center gap-1.5">-->
<!--					<UBadge-->
<!--						size="sm"-->
<!--						:color="attendanceBadge.color"-->
<!--						variant="subtle"-->
<!--						:label="attendanceBadge.label"-->
<!--					/>-->
<!--				</div>-->
<!--			</div>-->

			<div
				v-if="slot.assigned_character"
				class="flex "
			>
				<div
					v-if="showsBenchApplicationRows"
					class="w-full flex flex-row items-center gap-2 justify-between overflow-hidden"
				>
					<RosterSlotCharacter :slot="slot" :is-viewer="isViewerAssignedCharacter" avatar-class="xl:max-2xl:hidden" />
					<div class="flex max-w-1/2 shrink-0 flex-col gap-1">
						<div
							v-for="group in benchApplicationFieldGroups"
							:key="group.question_key"
							class="flex flex-wrap items-center gap-1"
						>
							<img
								v-for="(item, itemIndex) in group.items"
								:key="`${group.question_key}-${itemIndex}-${item.label}`"
								:src="item.iconUrl"
								:alt="item.label"
								:title="item.label"
								class="h-5 w-5 rounded-none object-contain"
							>
						</div>
					</div>
				</div>
				<div v-else class="flex min-w-0 flex-1 flex-col gap-1 overflow-hidden">
					<div class="flex min-w-0 items-center gap-2 overflow-hidden">
						<RosterSlotCharacter :slot="slot" :is-viewer="isViewerAssignedCharacter" avatar-class="xl:max-2xl:hidden" />
						<div
							v-if="showsInlineSlotIcons"
							class="ml-auto flex shrink-0 items-center gap-1"
						>
							<img
								v-for="field in iconFieldEntries"
								:key="field.id"
								:src="field.iconUrl || undefined"
								:alt="field.value || field.label"
								:title="field.value || field.label"
								class="h-6 w-6 rounded-none object-contain"
							>
						</div>
					</div>

					<div
						v-if="visibleFieldEntries.length > 0"
						class="ml-10 flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] leading-tight xl:max-2xl:ml-0"
					>
						<span
							v-for="field in visibleFieldEntries"
							:key="field.id"
							class="inline-flex min-w-0 max-w-full items-center gap-1 group-data-[text-expanded]/roster-slot:items-start"
						>
							<span class="shrink-0 text-muted xl:max-2xl:hidden">{{ field.label }}</span>
							<AssignedHolsterTrigger v-if="field.source === 'bozja_holsters'" data-slot-detail :field-id="field.id" :label="field.value"
								class="truncate font-medium group-data-[text-expanded]/roster-slot:whitespace-normal group-data-[text-expanded]/roster-slot:wrap-anywhere" />
							<span v-else data-slot-detail class="min-w-0 truncate font-medium text-toned group-data-[text-expanded]/roster-slot:whitespace-normal group-data-[text-expanded]/roster-slot:wrap-anywhere">{{ field.value }}</span>
						</span>
					</div>
				</div>
			</div>
			<div v-else class="h-full flex items-center justify-center">
				<p class="text-sm text-muted">{{ t("groups.activities.management.roster.empty_slot") }}</p>
			</div>
		</div>
	</RosterSlotFrame>
</template>
