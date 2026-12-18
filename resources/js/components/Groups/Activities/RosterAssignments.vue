<script setup lang="ts">
import type { SlotDesignation } from "@/Types/ActivityRoster";
import axios from "axios";
import { computed, ref } from "vue";
import { availablePartyKeys } from '@/utils/rosterApplicationChoices';
import { route } from "ziggy-js";
import { useToast } from "@nuxt/ui/composables";
import { useI18n } from "vue-i18n";
import { provideRosterDiscordCopy } from "@/composables/useRosterDiscordCopy";
import { provideRosterDiscordSync } from "@/composables/useRosterDiscordSync";
import ActivitySlotCompositionCustomModal from "@/components/Groups/Activities/ActivitySlotCompositionCustomModal.vue";
import ActivityFillInSlotsSection from "@/components/Groups/Activities/ActivityFillInSlotsSection.vue";
import ActivityRosterSlotCard from "./ActivityRosterSlotCard.vue";
import RosterJobSummary from "./RosterJobSummary.vue";
import ActivityRosterPartyView from "@/components/Groups/Activities/ActivityRosterPartyView.vue";
import ActivityRosterRoleView from "@/components/Groups/Activities/ActivityRosterRoleView.vue";
import ActivityRosterListView from "@/components/Groups/Activities/ActivityRosterListView.vue";
import type { QueueApplication } from "@/Types/ActivityQueue";
import type { ActivityCompositionClassOption, ActivitySlot, ActivitySlotCompositionHintInput } from "@/Types/ActivityRoster";

const props = defineProps<{
	view: 'party' | 'role' | 'list'
	allianceWall?: boolean
    previewParties?: boolean
    hoveredPartySlotId?: number | null
	stackedParties?: boolean
	desktop?: boolean
	forkedTower?: boolean
	selectedParty?: number | null
	numberedSecondaryParties: boolean
	slots: ActivitySlot[]
	isSwapPending?: boolean
	pendingSwapSlotIds?: number[]
	cutSlotId?: number | null
	canReturnToQueue?: boolean
	canMarkMissing?: boolean
	canCheckIn?: boolean
	isFillInPending?: boolean
	groupSlug: string
	activityId: number
	discordSyncAvailableFrom?: string | null
	compositionClassOptions: ActivityCompositionClassOption[]
}>();

const emit = defineEmits<{
	jump: [firstSlotId: number]
	swapSlots: [payload: { sourceSlotId: number, targetSlotId: number }, event: DragEvent]
	assignApplicationToSlot: [payload: { slotId: number, application: QueueApplication }]
	clickSlot: [slotId: number]
	viewApplication: [slotId: number]
	returnSlotToQueue: [slotId: number]
	clearApplicationWarning: [slotId: number]
	moveSlotToBench: [slotId: number]
	moveSlotToFillIn: [slotId: number]
	markSlotMissing: [slotId: number]
	checkInSlot: [slotId: number]
	markSlotLate: [slotId: number]
	markSlotHost: [slotId: number]
	markSlotRaidLeader: [slotId: number]
	markSlotDesignation: [slotId: number, designation: SlotDesignation]
	checkInGroup: [groupKey: string]
	createFillInSlot: []
	slotsUpdated: [slots: ActivitySlot[]]
	cutSlot: [slotId: number]
	pasteCutSlot: [slotId: number]
	clearCutSlot: []
}>();

const { t } = useI18n();
const toast = useToast();
provideRosterDiscordCopy(() => props.groupSlug, () => props.activityId, () => props.slots);
provideRosterDiscordSync(() => props.groupSlug, () => props.activityId, () => props.discordSyncAvailableFrom, () => Boolean(props.isSwapPending || props.isFillInPending));
const draggedSlotId = defineModel<number | null>('draggedSlotId', { default: null });
const previewPartyKeys = computed(() => {
    if (!props.previewParties) return;
    const slotId = draggedSlotId.value ?? props.hoveredPartySlotId;
    if (slotId == null) return;
    return availablePartyKeys(props.slots.find(slot => slot.id === slotId));
});
const dropTargetSlotId = ref<number | null>(null);
const isCompositionHintPending = ref(false);
const compositionHintModalOpen = ref(false);
const compositionHintSlotId = ref<number | null>(null);
const firstAvailableBenchSlotId = computed(() => (
	props.slots.find((slot) => slot.is_bench && slot.assigned_character_id === null)?.id ?? null
));
const fillInSlots = computed(() => props.slots.filter((slot) => slot.is_fill_in));
const currentViewSlots = computed(() => (
	props.view === 'list'
		? props.slots.filter((slot) => !slot.is_fill_in)
		: props.slots
));
const canShowListFillIns = computed(() => (
	props.view === 'list' && (fillInSlots.value.length > 0 || Boolean(props.canReturnToQueue))
));
const cutSlotIsBench = computed(() => (
	props.cutSlotId === null || props.cutSlotId === undefined
		? null
		: props.slots.find((slot) => slot.id === props.cutSlotId)?.is_bench ?? null
));
const compositionHintSlot = computed(() => (
	compositionHintSlotId.value === null
		? null
		: props.slots.find((slot) => slot.id === compositionHintSlotId.value) ?? null
));

const currentViewComponent = computed(() => {
	if (props.view === 'role') {
		return ActivityRosterRoleView;
	}

	if (props.view === 'list') {
		return ActivityRosterListView;
	}

	return ActivityRosterPartyView;
});

const currentViewProps = computed(() => (
	props.view === 'party'
		? {
			allianceWall: props.allianceWall,
			stackedParties: props.stackedParties,
			previewPartyKeys: previewPartyKeys.value,
			groupSlug: props.groupSlug,
			activityId: props.activityId,
		}
		: {}
));

const handleDragStart = (slotId: number) => {
	draggedSlotId.value = slotId;
};

const handleDragEnd = () => {
	draggedSlotId.value = null;
	dropTargetSlotId.value = null;
};

const canMoveBetweenSlots = (sourceSlotId: number, targetSlotId: number) => {
	const sourceSlot = props.slots.find((slot) => slot.id === sourceSlotId);
	const targetSlot = props.slots.find((slot) => slot.id === targetSlotId);

	return Boolean(
		sourceSlot
		&& targetSlot
		&& !(sourceSlot.assigned_character_id && targetSlot.assigned_character_id && sourceSlot.slot_kind !== targetSlot.slot_kind),
	);
};

const handleDragEnter = (slotId: number) => {
	if (draggedSlotId.value === slotId) {
		dropTargetSlotId.value = null;
		return;
	}

	if (draggedSlotId.value !== null && !canMoveBetweenSlots(draggedSlotId.value, slotId)) {
		dropTargetSlotId.value = null;
		return;
	}

	dropTargetSlotId.value = slotId;
};

const handleDragLeave = (slotId: number) => {
	if (dropTargetSlotId.value === slotId) {
		dropTargetSlotId.value = null;
	}
};

const handleDropSlot = (targetSlotId: number, event: DragEvent) => {
	if (
		draggedSlotId.value === null
		|| draggedSlotId.value === targetSlotId
		|| props.isSwapPending
		|| !canMoveBetweenSlots(draggedSlotId.value, targetSlotId)
	) {
		handleDragEnd();
		return;
	}

	emit('swapSlots', {
		sourceSlotId: draggedSlotId.value,
		targetSlotId,
	}, event);

	handleDragEnd();
};

const openCompositionHintModal = (slot: ActivitySlot) => {
	compositionHintSlotId.value = slot.id;
	compositionHintModalOpen.value = true;
};

const replaceSlotCompositionHints = async (payload: { slotId: number, compositionHints: ActivitySlotCompositionHintInput[] }) => {
	if (isCompositionHintPending.value) {
		return;
	}

	isCompositionHintPending.value = true;

	try {
		const response = await axios.post(route("groups.dashboard.activities.slot-composition-hints.update", {
			group: props.groupSlug,
			activity: props.activityId,
			slot: payload.slotId,
		}), {
			composition_hints: payload.compositionHints,
		});

		const updatedSlots = Array.isArray(response.data?.slots)
			? response.data.slots as ActivitySlot[]
			: [];

		if (updatedSlots.length > 0) {
			emit("slotsUpdated", updatedSlots);
		}

		compositionHintModalOpen.value = false;
		compositionHintSlotId.value = null;
	} catch {
		toast.add({
			title: t("general.error"),
			description: t("groups.activities.management.roster.composition_hint_update_failed"),
			color: "error",
			icon: "i-lucide-octagon-alert",
		});
	} finally {
		isCompositionHintPending.value = false;
	}
};
const showDetailedRoster = computed(() => !props.stackedParties || props.desktop);
const seatState = computed(() => ({
	draggedSlotId: draggedSlotId.value,
	dropTargetSlotId: dropTargetSlotId.value,
	isSwapPending: props.isSwapPending || isCompositionHintPending.value,
	cutSlotId: props.cutSlotId,
	cutSlotIsBench: cutSlotIsBench.value,
	canReturnToQueue: props.canReturnToQueue,
	canMoveToBench: firstAvailableBenchSlotId.value !== null,
	canMoveToFillIn: props.canReturnToQueue,
	canMarkMissing: props.canMarkMissing,
	canCheckIn: props.canCheckIn,
}));
const seatEvents = {
	dragStart: handleDragStart,
	dragEnd: handleDragEnd,
	dragEnter: handleDragEnter,
	dragLeave: handleDragLeave,
	dropSlot: handleDropSlot,
	dropApplication: (payload: { slotId: number, application: QueueApplication }) => emit('assignApplicationToSlot', payload),
	clickSlot: (id: number) => emit('clickSlot', id),
	viewApplication: (id: number) => emit('viewApplication', id),
	returnSlotToQueue: (id: number) => emit('returnSlotToQueue', id),
	clearApplicationWarning: (id: number) => emit('clearApplicationWarning', id),
	moveSlotToBench: (id: number) => emit('moveSlotToBench', id),
	moveSlotToFillIn: (id: number) => emit('moveSlotToFillIn', id),
	markSlotMissing: (id: number) => emit('markSlotMissing', id),
	checkInSlot: (id: number) => emit('checkInSlot', id),
	markSlotLate: (id: number) => emit('markSlotLate', id),
	markSlotHost: (id: number) => emit('markSlotHost', id),
	markSlotRaidLeader: (id: number) => emit('markSlotRaidLeader', id),
	markSlotDesignation: (id: number, designation: SlotDesignation) => emit('markSlotDesignation', id, designation),
	cutSlot: (id: number) => emit('cutSlot', id),
	pasteCutSlot: (id: number) => emit('pasteCutSlot', id),
	clearCutSlot: () => emit('clearCutSlot'),
	replaceCompositionHints: replaceSlotCompositionHints,
	customizeCompositionHints: openCompositionHintModal,
};
</script>

<template>
	<section class="flex flex-col gap-4 transition-all duration-300 ease-in-out">
        <h2 v-if="!allianceWall" class="font-semibold text-lg text-toned">
			{{ t('groups.activities.management.roster.title') }}
		</h2>

		<RosterJobSummary v-if="stackedParties" :slots="slots" :numbered="numberedSecondaryParties" :desktop="!!desktop"
            :preview-party-keys="previewPartyKeys"
            @drag-start="handleDragStart" @drag-end="handleDragEnd"
			:forked-tower="!!forkedTower" :selected-party="selectedParty ?? null" :locked="!canReturnToQueue || !!seatState.isSwapPending"
			@edit="seatEvents.clickSlot" @assign="seatEvents.dropApplication" @swap="(move, event) => emit('swapSlots', move, event)" @jump="emit('jump', $event)">
			<template #desktop-seat="{ slot, party }">
				<ActivityRosterSlotCard :slot="slot" :summary="{ party, icons: forkedTower ? 'both' : 'class' }"
					v-bind="seatState" :is-pending-swap="pendingSwapSlotIds?.includes(slot.id)"
					:is-swap-pending="!canReturnToQueue || seatState.isSwapPending" v-on="seatEvents" />
			</template>
		</RosterJobSummary>

		<ActivityFillInSlotsSection
			v-if="showDetailedRoster && canShowListFillIns"
			v-bind="seatState" v-on="seatEvents"
			:slots="fillInSlots"
			:is-creating="isFillInPending"
			:can-create="canReturnToQueue"
			:pending-swap-slot-ids="pendingSwapSlotIds"
			@create-fill-in-slot="emit('createFillInSlot')"
		/>

		<component
			v-if="showDetailedRoster && currentViewSlots.length > 0"
			:is="currentViewComponent"
			:slots="currentViewSlots"
			:numbered-secondary-parties="numberedSecondaryParties"
			:pending-swap-slot-ids="pendingSwapSlotIds"
			:fill-in-slots="fillInSlots"
			:is-creating-fill-in="isFillInPending"
			v-bind="{ ...seatState, ...currentViewProps }" v-on="seatEvents"
			@check-in-group="emit('checkInGroup', $event)"
			@create-fill-in-slot="emit('createFillInSlot')"
			@slots-updated="emit('slotsUpdated', $event)"
		/>

		<div
			v-else-if="showDetailedRoster"
			class="border border-dashed border-default bg-muted/10 px-4 py-10 text-center text-sm text-muted"
		>
			{{ t('groups.activities.management.roster.empty') }}
		</div>

		<ActivitySlotCompositionCustomModal
			v-model:open="compositionHintModalOpen"
			:slot="compositionHintSlot"
			:class-options="compositionClassOptions"
			:is-submitting="isCompositionHintPending"
			@save="replaceSlotCompositionHints"
		/>
	</section>
</template>
