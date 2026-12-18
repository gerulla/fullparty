<script setup lang="ts">
import type { SlotDesignation } from "@/Types/ActivityRoster";
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import { useRosterParties } from "@/composables/useRosterParties";
import RosterWallPartyHeader from "./RosterWallPartyHeader.vue";
import ActivityFillInSlotsSection from "@/components/Groups/Activities/ActivityFillInSlotsSection.vue";
import ActivityPartyCompositionApplyAllButton from "@/components/Groups/Activities/ActivityPartyCompositionApplyAllButton.vue";
import ActivityPartyCompositionPresetSelect from "@/components/Groups/Activities/ActivityPartyCompositionPresetSelect.vue";
import ActivityRosterSlotCard from "@/components/Groups/Activities/ActivityRosterSlotCard.vue";
import RosterSectionCard from "./RosterSectionCard.vue";
import type { QueueApplication } from "@/Types/ActivityQueue";
import type { ActivitySlot, ActivitySlotCompositionHintInput } from "@/Types/ActivityRoster";

const props = defineProps<{
	slots: ActivitySlot[]
	allianceWall?: boolean
	stackedParties?: boolean
	numberedSecondaryParties: boolean
	draggedSlotId?: number | null
    previewPartyKeys?: string[]
	dropTargetSlotId?: number | null
	isSwapPending?: boolean
	pendingSwapSlotIds?: number[]
	cutSlotId?: number | null
	cutSlotIsBench?: boolean | null
	canReturnToQueue?: boolean
	canMoveToBench?: boolean
	canMoveToFillIn?: boolean
	canMarkMissing?: boolean
	canCheckIn?: boolean
	fillInSlots?: ActivitySlot[]
	isCreatingFillIn?: boolean
	groupSlug: string
	activityId: number
}>();

const emit = defineEmits<{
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
	checkInGroup: [groupKey: string]
	createFillInSlot: []
	slotsUpdated: [slots: ActivitySlot[]]
	cutSlot: [slotId: number]
	pasteCutSlot: [slotId: number]
	clearCutSlot: []
	replaceCompositionHints: [payload: { slotId: number, compositionHints: ActivitySlotCompositionHintInput[] }]
	customizeCompositionHints: [slot: ActivitySlot]
}>();

const { t } = useI18n();
const slotGroups = useRosterParties(() => props.slots, () => props.numberedSecondaryParties);
const sideBySide = computed(() => props.allianceWall && !props.stackedParties);

const mainSlotGroups = computed(() => slotGroups.value.filter((group) => group.key !== "bench"));
const firstMainSlotGroupKey = computed(() => mainSlotGroups.value[0]?.key ?? null);
const hasMultipleMainSlotGroups = computed(() => mainSlotGroups.value.length > 1);
const benchGroup = computed(() => {
	const benchSlots = [...props.slots]
		.filter((slot) => slot.is_bench)
		.sort((left, right) => left.sort_order - right.sort_order);

	return benchSlots.length > 0
		? {
			key: "bench",
			label: t("groups.activities.management.roster.bench"),
			slots: benchSlots,
		}
		: null;
});
const canShowFillIns = computed(() => (props.fillInSlots?.length ?? 0) > 0 || Boolean(props.canReturnToQueue));
const hasRosterSections = computed(() => slotGroups.value.length > 0 || canShowFillIns.value || benchGroup.value !== null);
</script>

<template>
	<div v-if="hasRosterSections" class="flex flex-col gap-4">
		<div :class="sideBySide ? ['alliance-wall', { 'single-party': slotGroups.length === 1 }] : 'contents'"
			:style="sideBySide ? { '--party-count': slotGroups.length } : undefined">
		<section
			v-for="group in slotGroups"
			:key="group.key"
            :data-party-preview="previewPartyKeys && group.key !== 'bench' ? (previewPartyKeys.includes(group.key) ? 'available' : 'dimmed') : undefined"
			:id="stackedParties ? 'assignment-party-' + group.slots[0].id : undefined"
			:tabindex="stackedParties ? -1 : undefined"
			:class="stackedParties ? 'min-w-0 scroll-mt-[calc(var(--ui-header-height,4rem)+1rem)] rounded-2xl bg-elevation-1 p-4 shadow-sm ring-1 ring-default focus-visible:outline-primary dark:bg-elevation-2' : allianceWall ? 'min-w-0' : 'border border-default bg-muted shadow-sm transition-all duration-300 ease-in-out dark:bg-elevated/50'"
			:style="sideBySide && slotGroups.length > 1 ? { gridRow: `1 / span ${group.slots.length + 1}` } : undefined"
		>
			<RosterWallPartyHeader v-if="allianceWall" :label="group.label" :group-key="group.key" :slots="group.slots" :stacked="stackedParties"
                :group-slug="groupSlug" :activity-id="activityId" :can-edit="!!canReturnToQueue && !isSwapPending"
                :can-check-in="!!canCheckIn && !isSwapPending" :can-apply-to-all="group.key === firstMainSlotGroupKey && hasMultipleMainSlotGroups"
                @slots-updated="emit('slotsUpdated', $event)" @check-in="emit('checkInGroup', group.key)" />
            <header v-else class="border-b border-default px-5 py-4">
				<div class="flex items-center justify-between gap-3">
					<div class="flex items-center gap-3">
						<div class="flex h-9 w-9 items-center justify-center rounded-sm bg-primary text-sm font-semibold text-inverted">
							{{ group.label.charAt(0) }}
						</div>

						<div class="flex flex-wrap items-center gap-3">
							<h3 class="font-semibold text-lg text-toned">
								{{ group.label }}
							</h3>

							<UBadge
								color="neutral"
								variant="outline"
								:label="`${group.slots.filter((slot) => slot.assigned_character_id !== null).length}/${group.slots.length}`"
							/>

							<ActivityPartyCompositionPresetSelect
								v-if="group.key !== 'bench'"
								:group-slug="groupSlug"
								:activity-id="activityId"
								:group-key="group.key"
								:slots="group.slots"
								:disabled="isSwapPending || !canReturnToQueue"
								@slots-updated="emit('slotsUpdated', $event)"
							/>

							<ActivityPartyCompositionApplyAllButton
								v-if="group.key === firstMainSlotGroupKey && hasMultipleMainSlotGroups"
								:group-slug="groupSlug"
								:activity-id="activityId"
								:source-group-key="group.key"
								:disabled="isSwapPending || !canReturnToQueue"
								@slots-updated="emit('slotsUpdated', $event)"
							/>
						</div>
					</div>

					<UButton
						v-if="group.key !== 'bench'"
						color="neutral"
						variant="ghost"
						icon="i-lucide-user-check"
						:label="t('groups.activities.management.roster.check_in_all')"
						:disabled="!canCheckIn || isSwapPending || !group.slots.some((slot) => slot.assigned_character_id !== null && slot.attendance_status !== 'checked_in')"
						@click="emit('checkInGroup', group.key)"
					/>
				</div>
			</header>

			<div class="party-slots" :class="stackedParties ? 'grid auto-rows-fr grid-cols-4 gap-2' : allianceWall ? 'wall-stack grid content-start gap-1.5' : 'grid grid-cols-1 gap-3 px-5 py-5 transition-all duration-300 ease-in-out md:grid-cols-2 xl:grid-cols-4'">
				<ActivityRosterSlotCard
					v-for="slot in group.slots"
					:key="slot.id"
					:slot="slot"
					:numbered-secondary-parties="numberedSecondaryParties"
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
		</section>

		</div>

		<ActivityFillInSlotsSection
			v-if="canShowFillIns"
			:slots="fillInSlots ?? []"
			:dragged-slot-id="draggedSlotId"
			:drop-target-slot-id="dropTargetSlotId"
			:is-swap-pending="isSwapPending"
			:is-creating="isCreatingFillIn"
			:can-create="canReturnToQueue"
			:pending-swap-slot-ids="pendingSwapSlotIds"
			:cut-slot-id="cutSlotId"
			:cut-slot-is-bench="cutSlotIsBench"
			:can-return-to-queue="canReturnToQueue"
			:can-move-to-bench="canMoveToBench"
			:can-move-to-fill-in="canMoveToFillIn"
			:can-mark-missing="canMarkMissing"
			:can-check-in="canCheckIn"
			@create-fill-in-slot="emit('createFillInSlot')"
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

		<RosterSectionCard v-if="benchGroup" kind="bench" :legacy="!allianceWall" legacy-initial
			:count="benchGroup.slots.filter(slot => slot.assigned_character_id !== null).length" :total="benchGroup.slots.length">
			<div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4">
				<ActivityRosterSlotCard
					v-for="slot in benchGroup.slots"
					:key="slot.id"
					:slot="slot"
					:numbered-secondary-parties="numberedSecondaryParties"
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
		</RosterSectionCard>
	</div>
</template>

<style scoped>
.alliance-wall {
    --visible-parties: 1;
    --party-gap: .5rem;
    --columns: min(var(--party-count), var(--visible-parties));
    display: grid;
    grid-auto-flow: column;
    grid-auto-columns: calc((100% + var(--party-gap)) / var(--columns) - var(--party-gap));
    column-gap: var(--party-gap);
    row-gap: .375rem;
    overflow-x: auto;
    overscroll-behavior-x: contain;
    padding: 2px 2px .5rem;
    scroll-padding-inline: 2px;
    scroll-snap-type: x proximity;
}
.alliance-wall > section { scroll-snap-align: start; }
.alliance-wall:not(.single-party) > section {
    display: grid;
    grid-template-rows: subgrid;
}
.alliance-wall:not(.single-party) .wall-stack {
    grid-row: 2 / -1;
    grid-template-rows: subgrid;
}
@media (width >= 40rem) {
    .alliance-wall { --visible-parties: 2; }
}
@media (width >= 48rem) {
    .alliance-wall { --visible-parties: 3; }
    .single-party .wall-stack { grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); }
}
@media (width >= 80rem) {
    .alliance-wall { --visible-parties: 6; }
}
</style>
