<script setup lang="ts">
import TentativeJobIcon from './TentativeJobIcon.vue';
import { translatePhantomJobName } from '@/utils/characterJobTranslations';
import { useRosterWallTone } from '@/composables/useRosterWallComposition';
import { useRosterSquads } from '@/composables/useRosterSquads';
import ActivitySlotApplicationMatches from './ActivitySlotApplicationMatches.vue';
import { useRunOverviewPreferences } from '@/composables/useRunOverviewPreferences';
import { runOverviewSlotTone } from '@/utils/runOverviewSlotTone';
import { getRunParticipationColor } from "@/utils/runParticipationMeta"
import type { SlotDesignation } from "@/Types/ActivityRoster";
import type { ContextMenuItem } from "@nuxt/ui";
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import { usePage } from "@inertiajs/vue3";
import { localizedValue } from "@/utils/localizedValue";
import { specialistDesignationActions, specialistDesignationMarkers } from "@/utils/specialistDesignations";
import { displayActivityPartyLabel, displayActivitySlotLabel } from "@/utils/activityPartyLabels";
import { getQueueApplicationDragData, isQueueApplicationDrag, setRosterSlotDragData } from "@/components/Groups/Activities/rosterDragData";
import type { LocalizedText } from "@/Types/Common";
import type { QueueApplication } from "@/Types/ActivityQueue";
import type { ActivitySlot } from "@/Types/ActivityRoster";
import { useRosterDiscordCopyMenu } from "@/composables/useRosterDiscordCopy";
import { useRosterDiscordSyncMenu } from "@/composables/useRosterDiscordSync";

const squads = useRosterSquads();
const props = defineProps<{
	slots: ActivitySlot[]
	numberedSecondaryParties: boolean
	draggedSlotId?: number | null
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
	createFillInSlot: []
	cutSlot: [slotId: number]
	pasteCutSlot: [slotId: number]
	clearCutSlot: []
}>();

const { t, locale } = useI18n();
const wallTone = useRosterWallTone();
const wallPreferences = wallTone ? useRunOverviewPreferences() : null;
const page = usePage();
const discordCopyMenuItems = useRosterDiscordCopyMenu();
const discordSyncMenuItems = useRosterDiscordSyncMenu();
const fallbackLocale = computed(() => String(page.props.locale?.fallback ?? 'en'));

const localizedText = (value: LocalizedText, fallback: string) => (
	localizedValue(value, locale.value, fallbackLocale.value) || fallback
);

const handleDragStart = (event: DragEvent, slot: ActivitySlot) => {
	if (!slot.assigned_character_id || props.isSwapPending) {
		event.preventDefault();
		return;
	}

	event.dataTransfer?.setData('text/plain', String(slot.id));
	setRosterSlotDragData(event, slot);
	if (event.dataTransfer) {
		event.dataTransfer.effectAllowed = 'move';
	}

	emit('dragStart', slot.id);
};

const handleDragOver = (event: DragEvent, slotId: number) => {
	if (props.isSwapPending) {
		return;
	}

	if (isQueueApplicationDrag(event)) {
		event.preventDefault();

		if (event.dataTransfer) {
			event.dataTransfer.dropEffect = 'copy';
		}

		emit('dragEnter', slotId);
		return;
	}

	if (props.draggedSlotId === null || props.draggedSlotId === undefined) {
		return;
	}

	event.preventDefault();

	if (event.dataTransfer) {
		event.dataTransfer.dropEffect = 'move';
	}

	emit('dragEnter', slotId);
};

const handleDrop = (event: DragEvent, slotId: number) => {
	if (props.isSwapPending) {
		return;
	}

	const droppedApplication = getQueueApplicationDragData(event);

	if (droppedApplication) {
		event.preventDefault();
		emit('dropApplication', {
			slotId,
			application: droppedApplication,
		});
		return;
	}

	event.preventDefault();
	emit('dropSlot', slotId, event);
};

const handleRowClick = (slot: ActivitySlot) => {
	if (props.isSwapPending) {
		return;
	}

	emit('clickSlot', slot.id);
};

const isCutSourceSlot = (slot: ActivitySlot) => (
	props.cutSlotId === slot.id && Boolean(slot.assigned_character_id)
);

const canPasteCutSlotTo = (slot: ActivitySlot) => (
	props.cutSlotId !== null
	&& props.cutSlotId !== undefined
	&& props.cutSlotId !== slot.id
	&& props.cutSlotIsBench !== null
	&& props.cutSlotIsBench !== undefined
	&& (!slot.assigned_character_id || props.cutSlotIsBench === slot.is_bench)
	&& !props.isSwapPending
);

const hasContextMenuItems = (items: ContextMenuItem[][]) => items.some((group) => group.length > 0);

const cutContextMenuItems = (slot: ActivitySlot): ContextMenuItem[] => {
	if (!slot.assigned_character_id) {
		return [];
	}

	if (isCutSourceSlot(slot)) {
		return [
			{
				label: t('groups.activities.management.roster.cancel_cut_assignment_action'),
				icon: 'i-lucide-x',
				disabled: props.isSwapPending,
				onSelect: () => emit('clearCutSlot'),
			},
		];
	}

	return [
		{
			label: t('groups.activities.management.roster.cut_assignment_action'),
			icon: 'i-lucide-scissors',
			disabled: props.isSwapPending,
			onSelect: () => emit('cutSlot', slot.id),
		},
	];
};

const pasteContextMenuItems = (slot: ActivitySlot): ContextMenuItem[][] => (
	canPasteCutSlotTo(slot)
		? [
			[
				{
					label: t('groups.activities.management.roster.paste_assignment_action'),
					icon: 'i-lucide-clipboard-paste',
					onSelect: () => emit('pasteCutSlot', slot.id),
				},
			],
		]
		: []
);

const buildSlotContextMenuItems = (slot: ActivitySlot): ContextMenuItem[][] => {
	if (!slot.assigned_character_id) {
		return pasteContextMenuItems(slot);
	}

	return [
		[
			...discordCopyMenuItems(slot),
			...discordSyncMenuItems(slot),
			...(slot.assignment_application_id !== null
				? [{
					label: t('groups.activities.management.roster.view_application_action'),
					icon: 'i-lucide-file-user',
					disabled: props.isSwapPending,
					onSelect: () => emit('viewApplication', slot.id),
				}]
				: []),
			...(slot.application_review_required
				? [{
					label: t('groups.activities.management.roster.clear_application_warning_action'),
					icon: 'i-lucide-triangle-alert',
					color: 'warning' as const,
					disabled: !props.canReturnToQueue || props.isSwapPending,
					onSelect: () => emit('clearApplicationWarning', slot.id),
				}]
				: []),
		],
		[
			{
				label: slot.attendance_status === 'late'
					? t('groups.activities.management.roster.unmark_late_action')
					: slot.attendance_status === 'checked_in'
						? t('groups.activities.management.roster.undo_check_in')
						: t('groups.activities.management.roster.check_in_action'),
				icon: 'i-lucide-user-check',
				disabled: slot.is_bench || !props.canCheckIn || props.isSwapPending,
				onSelect: () => emit('checkInSlot', slot.id),
			},
			{
				label: t('groups.activities.management.roster.mark_late_action'),
				icon: 'i-lucide-clock-alert',
				disabled: slot.is_bench || !props.canCheckIn || props.isSwapPending || slot.attendance_status === 'late',
				onSelect: () => emit('markSlotLate', slot.id),
			},
			{
				label: t('groups.activities.management.roster.mark_missing_action'),
				icon: 'i-lucide-user-x',
				disabled: !props.canMarkMissing || props.isSwapPending,
				onSelect: () => emit('markSlotMissing', slot.id),
			},
		],
		[
			{
				label: slot.is_host
					? t('groups.activities.management.roster.unmark_host_action')
					: t('groups.activities.management.roster.mark_host_action'),
				icon: 'i-lucide-badge-check',
				color: 'info',
				disabled: slot.is_bench || slot.is_fill_in || props.isSwapPending,
				onSelect: () => emit('markSlotHost', slot.id),
			},
			{
				label: slot.is_raid_leader
					? t('groups.activities.management.roster.unmark_raid_leader_action')
					: t('groups.activities.management.roster.mark_raid_leader_action'),
				icon: 'i-lucide-crown',
				color: 'warning',
				disabled: slot.is_bench || props.isSwapPending,
				onSelect: () => emit('markSlotRaidLeader', slot.id),
			},
			...specialistDesignationActions(slot, t, (slotId, designation) => emit('markSlotDesignation', slotId, designation), Boolean(props.isSwapPending)),
		],
		[
			...(slot.is_bench
				? [{
					label: t('groups.activities.management.roster.move_to_fill_in_action'),
					icon: 'i-lucide-user-plus',
					disabled: !props.canMoveToFillIn || props.isSwapPending,
					onSelect: () => emit('moveSlotToFillIn', slot.id),
				}]
				: []),
			{
				label: t('groups.activities.management.roster.move_to_bench_action'),
				icon: 'i-lucide-arrow-down-to-line',
				disabled: slot.is_bench || !props.canMoveToBench || props.isSwapPending,
				onSelect: () => emit('moveSlotToBench', slot.id),
			},
			{
				label: t('groups.activities.management.roster.change_assignment_action'),
				icon: 'i-lucide-pencil',
				disabled: slot.is_bench || props.isSwapPending,
				onSelect: () => emit('clickSlot', slot.id),
			},
			{
				label: slot.assignment_source === 'manual'
					? t('groups.activities.management.roster.remove_from_slot_action')
					: t('groups.activities.management.roster.return_to_queue_action'),
				icon: slot.assignment_source === 'manual' ? 'i-lucide-user-minus' : 'i-lucide-undo-2',
				color: 'error',
				disabled: slot.assignment_source === 'manual'
					? props.isSwapPending
					: !props.canReturnToQueue || !slot.can_return_to_queue || props.isSwapPending,
				onSelect: () => emit('returnSlotToQueue', slot.id),
			},
		],
		cutContextMenuItems(slot),
		...pasteContextMenuItems(slot),
	].filter((group) => group.length > 0);
};

const tentativeJobs = (slot: ActivitySlot) => slot.field_values.find(field => field.source === 'phantom_jobs')?.tentative_phantom_jobs ?? [];
const rows = computed(() => [...props.slots]
	.sort((left, right) => left.sort_order - right.sort_order)
	.map((slot) => ({
		id: slot.id,
		slot,
		groupLabel: displayActivityPartyLabel(
			slot.group_key,
			localizedText(slot.group_label, slot.group_key),
			props.numberedSecondaryParties,
			t("groups.activities.overview.board.party_label"),
		),
		slotLabel: displayActivitySlotLabel(
			slot.group_key,
			slot.position_in_group,
			localizedText(slot.slot_label, slot.slot_key),
			props.numberedSecondaryParties,
			t("groups.activities.overview.board.party_label"),
		),
		statusLabel: tentativeJobs(slot).length ? t('groups.activities.management.tentative_jobs.status') : slot.assigned_character_id
			? (slot.attendance_status === 'checked_in'
				? t('groups.activities.management.roster.checked_in')
				: slot.attendance_status === 'late'
					? t('groups.activities.management.roster.late')
					: t('groups.activities.management.roster.assigned'))
			: t('groups.activities.management.roster.open'),
		statusColor: tentativeJobs(slot).length ? 'warning' : slot.assigned_character_id
			? (slot.attendance_status === 'checked_in'
				? getRunParticipationColor('checked_in')
				: slot.attendance_status === 'late'
					? getRunParticipationColor('late')
					: getRunParticipationColor('assigned'))
			: 'neutral',
		designationBadges: [
			slot.is_host
				? { label: t('groups.activities.management.roster.host_badge'), color: 'info' as const }
				: null,
			slot.is_raid_leader
				? { label: t('groups.activities.management.roster.raid_leader_badge'), color: 'warning' as const }
				: null,
		].filter((badge): badge is { label: string, color: 'info' | 'warning' } => Boolean(badge)),
		specialistBadges: specialistDesignationMarkers(slot).map(marker => ({ ...marker, label: t(marker.labelKey) })),
		rowToneClass: tentativeJobs(slot).length ? 'border-orange-500/60 bg-orange-500/10' : slot.is_raid_leader && slot.is_host
			? 'border-amber-400/70 bg-amber-400/10 ring-2 ring-sky-400/50 hover:bg-amber-400/15'
			: slot.is_raid_leader
			? 'border-amber-400/70 bg-amber-400/10 hover:bg-amber-400/15'
			: slot.is_host
				? 'border-sky-400/70 bg-sky-400/10 hover:bg-sky-400/15'
				: 'border-default bg-muted hover:bg-background/70 dark:bg-elevated/50',
		contextMenuItems: buildSlotContextMenuItems(slot),
		fields: slot.assigned_character_id
			? slot.field_values.map((field) => localizedText(field.field_label, field.field_key))
			: [],
	})));
</script>

<template>
	<section class="flex flex-col gap-2">
		<div class="grid grid-cols-4 gap-4 border border-default bg-muted/50 px-5 py-4 text-left text-xs uppercase tracking-wide text-muted dark:bg-elevated/30">
			<div>{{ t('groups.activities.management.roster.list_headers.party') }}</div>
			<div>{{ t('groups.activities.management.roster.list_headers.slot') }}</div>
			<div>{{ t('groups.activities.management.roster.list_headers.details') }}</div>
			<div>{{ t('groups.activities.management.roster.list_headers.status') }}</div>
		</div>

		<div class="flex flex-col gap-2">
			<UContextMenu
				v-for="row in rows"
				:key="row.id"
				:items="row.contextMenuItems"
				:disabled="!hasContextMenuItems(row.contextMenuItems)"
			>
				<div
					class="grid grid-cols-4 items-center gap-4 border px-5 py-4 transition-colors duration-200"
					:data-roster-cell="row.id"
					:data-roster-occupant="row.slot.assigned_character_id"
					:class="[
						wallPreferences ? runOverviewSlotTone({ slot: row.slot, roleHighlights: !wallPreferences.plainDpsEnabled.value, compositionTone: wallTone?.(row.id) }) : row.rowToneClass,
						row.slot.assigned_character_id ? 'cursor-grab' : '',
                        squads?.dimmed(row.id) && 'roster-squad-muted',
						row.slot.id === cutSlotId && row.slot.assigned_character_id ? 'ring-2 ring-primary/70 ring-offset-2 ring-offset-background' : '',
						draggedSlotId === row.id ? 'bg-primary/10 opacity-70' : '',
						dropTargetSlotId === row.id && draggedSlotId !== row.id ? 'bg-white/8 shadow-[inset_0_0_0_2px_rgba(255,255,255,0.95)]' : '',
						pendingSwapSlotIds?.includes(row.id) ? 'bg-elevated/80 shadow-[inset_0_1px_0_rgba(255,255,255,0.08)]' : '',
					]"
					:draggable="Boolean(row.slot.assigned_character_id) && !isSwapPending"
					@dragstart="handleDragStart($event, row.slot)"
					@dragend="emit('dragEnd')"
					@dragenter.prevent="emit('dragEnter', row.id)"
					@dragleave.prevent="emit('dragLeave', row.id)"
					@dragover="handleDragOver($event, row.id)"
					@drop="handleDrop($event, row.id)"
					@click="handleRowClick(row.slot)"
				>
					<div class="text-sm font-medium text-toned">
						<USkeleton v-if="pendingSwapSlotIds?.includes(row.id)" class="h-5 w-24 bg-muted/70" />
						<template v-else>{{ row.groupLabel }}</template>
					</div>
					<div class="text-sm text-toned">
						<USkeleton v-if="pendingSwapSlotIds?.includes(row.id)" class="h-5 w-28 bg-muted/70" />
						<template v-else>{{ row.slotLabel }}
                            <ActivitySlotApplicationMatches v-if="squads?.status(row.id)" :matches="[]" :squad-status="squads.status(row.id)" />
                        </template>
					</div>
					<div>
						<div v-if="pendingSwapSlotIds?.includes(row.id)" class="flex flex-wrap gap-2">
							<USkeleton class="h-5 w-20 bg-muted/70" />
							<USkeleton class="h-5 w-24 bg-muted/70" />
							<USkeleton class="h-5 w-16 bg-muted/70" />
						</div>
						<div v-else class="flex flex-wrap gap-2">
                            <TentativeJobIcon v-for="job in tentativeJobs(row.slot)" :key="job.id" class="size-7"
                                :icon="job.icon_url" :label="translatePhantomJobName(t, job, job.name)" />
							<UBadge
								v-for="badge in row.designationBadges"
								:key="badge.label"
								:color="badge.color"
								variant="soft"
								:label="badge.label"
							/>
							<UBadge
								v-for="badge in row.specialistBadges"
								:key="badge.key"
								:color="badge.color"
								:class="badge.badgeClass"
								:icon="badge.icon"
								:label="badge.label"
								variant="soft"
							/>
							<UBadge
								v-for="field in row.fields"
								:key="field"
								color="neutral"
								variant="outline"
								:label="field"
							/>
						</div>
					</div>
					<div>
						<USkeleton v-if="pendingSwapSlotIds?.includes(row.id)" class="h-5 w-20 bg-muted/70" />
						<UBadge
							v-else
							:color="row.statusColor"
							variant="subtle"
							:label="row.statusLabel"
						/>
					</div>
				</div>
			</UContextMenu>
		</div>
	</section>
</template>
