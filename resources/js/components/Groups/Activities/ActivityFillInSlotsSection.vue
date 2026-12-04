<script setup lang="ts">
import type { SlotDesignation } from "@/Types/ActivityRoster";
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import ActivityRosterSlotCard from "@/components/Groups/Activities/ActivityRosterSlotCard.vue";
import RosterSectionCard from "./RosterSectionCard.vue";
import { useRosterWallTone } from "@/composables/useRosterWallComposition";
import type { QueueApplication } from "@/Types/ActivityQueue";
import type { ActivitySlot, ActivitySlotCompositionHintInput } from "@/Types/ActivityRoster";

const props = defineProps<{
	slots: ActivitySlot[]
	draggedSlotId?: number | null
	dropTargetSlotId?: number | null
	isSwapPending?: boolean
	isCreating?: boolean
	canCreate?: boolean
	pendingSwapSlotIds?: number[]
	cutSlotId?: number | null
	cutSlotIsBench?: boolean | null
	canReturnToQueue?: boolean
	canMoveToBench?: boolean
	canMoveToFillIn?: boolean
	canMarkMissing?: boolean
	canCheckIn?: boolean
}>();

const emit = defineEmits<{
	createFillInSlot: []
	dragStart: [slotId: number]
	dragEnd: []
	dragEnter: [slotId: number]
	dragLeave: [slotId: number]
	dropSlot: [slotId: number, event: DragEvent]
	dropApplication: [payload: { slotId: number, application: QueueApplication }]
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
	cutSlot: [slotId: number]
	pasteCutSlot: [slotId: number]
	clearCutSlot: []
	replaceCompositionHints: [payload: { slotId: number, compositionHints: ActivitySlotCompositionHintInput[] }]
	customizeCompositionHints: [slot: ActivitySlot]
}>();

const { t } = useI18n();
const wall = useRosterWallTone();

const sortedSlots = computed(() => [...props.slots].sort((left, right) => left.sort_order - right.sort_order));
const assignedCount = computed(() => props.slots.filter((slot) => slot.assigned_character_id !== null).length);
</script>

<template>
	<RosterSectionCard kind="fill-ins" :count="assignedCount" :total="slots.length" :legacy="!wall">
		<div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4" :class="{ 'auto-rows-fr': wall }">
			<div
				v-for="slot in sortedSlots"
				:key="slot.id"
				class="min-w-0" :class="wall ? 'grid' : 'flex flex-col gap-2'"
			>
				<ActivityRosterSlotCard
					:slot="slot"
					:dragged-slot-id="draggedSlotId"
					:drop-target-slot-id="dropTargetSlotId"
					:is-swap-pending="isSwapPending"
					:is-pending-swap="pendingSwapSlotIds?.includes(slot.id)"
					:cut-slot-id="cutSlotId"
					:cut-slot-is-bench="cutSlotIsBench"
					:can-return-to-queue="canReturnToQueue"
					:can-move-to-bench="canMoveToBench"
					:can-move-to-fill-in="canMoveToFillIn"
					:can-mark-missing="canMarkMissing"
					:can-check-in="canCheckIn"
					@drag-start="emit('dragStart', $event)"
					@drag-end="emit('dragEnd')"
					@drag-enter="emit('dragEnter', $event)"
					@drag-leave="emit('dragLeave', $event)"
					@drop-slot="(slotId, event) => emit('dropSlot', slotId, event)"
					@drop-application="emit('dropApplication', $event)"
					@cut-slot="emit('cutSlot', $event)"
					@paste-cut-slot="emit('pasteCutSlot', $event)"
					@clear-cut-slot="emit('clearCutSlot')"
					@click-slot="emit('clickSlot', $event)"
					@view-application="emit('viewApplication', $event)"
					@return-slot-to-queue="emit('returnSlotToQueue', $event)"
					@clear-application-warning="emit('clearApplicationWarning', $event)"
					@move-slot-to-bench="emit('moveSlotToBench', $event)"
					@move-slot-to-fill-in="emit('moveSlotToFillIn', $event)"
					@mark-slot-missing="emit('markSlotMissing', $event)"
					@check-in-slot="emit('checkInSlot', $event)"
					@mark-slot-late="emit('markSlotLate', $event)"
					@mark-slot-host="emit('markSlotHost', $event)"
					@mark-slot-raid-leader="emit('markSlotRaidLeader', $event)"
					@mark-slot-designation="(slotId, designation) => emit('markSlotDesignation', slotId, designation)"
					@replace-composition-hints="emit('replaceCompositionHints', $event)"
					@customize-composition-hints="emit('customizeCompositionHints', $event)"
				/>
			</div>

			<button
				type="button"
				class="flex items-center justify-center border border-dashed border-default bg-elevated/60 text-muted transition hover:border-primary hover:bg-primary/10 hover:text-primary disabled:cursor-not-allowed disabled:opacity-60"
				:class="wall ? 'min-h-22 rounded-lg' : 'min-h-36'"
				:disabled="!canCreate || isSwapPending || isCreating"
				:aria-label="t('groups.activities.management.roster.fill_ins.add')"
				@click="emit('createFillInSlot')"
			>
				<UIcon
					:name="isCreating ? 'i-lucide-loader-circle' : 'i-lucide-plus'"
					:class="[wall ? 'size-5' : 'size-8', { 'animate-spin': isCreating }]"
				/>
			</button>
		</div>
	</RosterSectionCard>
</template>
