<script setup lang="ts">
import { useRosterDragPreview } from '@/composables/useRosterDragPreview';
import { provideRosterSquads } from '@/composables/useRosterSquads';
import { updateSquadMembers } from '@/utils/rosterSquads';
import { useRosterPointerGestures } from '@/composables/useRosterPointerGestures';
import { useRosterDropReselection } from '@/composables/useRosterDropReselection';
import RadialMenu from '@/components/Shared/RadialMenu.vue';
import RosterChoiceWarnings from './RosterChoiceWarnings.vue';
import { assignmentFieldPayload } from './rosterAssignmentPicker';
import RosterHoverShortcuts from './RosterHoverShortcuts.vue';
import { useRunOverviewPreferences } from '@/composables/useRunOverviewPreferences';
import RecurringRunOptionsModal from './RecurringRunOptionsModal.vue';
import RosterWallToolbar from './RosterWallToolbar.vue';
import RosterEditorSkeleton from './RosterEditorSkeleton.vue';
import { provideRosterWallComposition } from '@/composables/useRosterWallComposition';
import { breakpointsTailwind, useBreakpoints, useEventListener } from '@vueuse/core';
import axios from "axios";
import type { ActivityDetails, ActivityManagementPatch, ActivityManagementWarning, DuplicateActivityPayload, SlotDesignation } from "@/Types/ActivityManagement";
import type { ManualAssignmentCharacter, QueueApplication } from "@/Types/ActivityQueue";
import type { ActivitySlotFieldSelection } from "@/Types/ActivityHolsters";
import type { ActivityFillInPartyOption, ActivitySlot, RosterMove, RosterDropSelection } from "@/Types/ActivityRoster";
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import type { RunCompletionPayload } from "@/Types/ActivityManagement";
import { useI18n } from "vue-i18n";
import { router, useForm, usePage } from "@inertiajs/vue3";
import { localizedValue } from "@/utils/localizedValue";
import { isArchivedActivityStatus, rosterEditorStage } from "@/utils/activityLifecycle";
import { useMinuteTicker } from "@/composables/useMinuteTicker";
import { buildActivityCompletionSummary } from "@/utils/buildActivityCompletionSummary";
import { route } from "ziggy-js";
import { useToast } from "@nuxt/ui/composables";
import RosterOperationsPanel from "./RosterOperationsPanel.vue";
import ExternalRosterModal from "./ExternalRosterModal.vue";
import PostRunInvitationsModal from "./PostRunInvitationsModal.vue";
import ActivityCompletionSummaryPanel from "./ActivityCompletionSummaryPanel.vue";
import ActivityManagementWarningsPanel from "@/components/Groups/Activities/ActivityManagementWarningsPanel.vue";
import RosterAssignments from "@/components/Groups/Activities/RosterAssignments.vue";
import ApplicantQueue from "@/components/Groups/Activities/ApplicantQueue.vue";
import ApplicantQueueDetailsModal from "@/components/Groups/Activities/ApplicantQueueDetailsModal.vue";
import AssignApplicantToSlotModal from "@/components/Groups/Activities/AssignApplicantToSlotModal.vue";
import ManualAssignCharacterToSlotModal from "@/components/Groups/Activities/ManualAssignCharacterToSlotModal.vue";
import CompleteActivityModal from "@/components/Groups/Activities/CompleteActivityModal.vue";
import RunStageConfirmationModal from "@/components/Groups/Activities/RunStageConfirmationModal.vue";
import PartyFinderInfoModal from "@/components/Groups/Activities/PartyFinderInfoModal.vue";
import DuplicateActivityModal from "@/components/Groups/Activities/DuplicateActivityModal.vue";
import ConfirmationModal from "@/components/Shared/Modals/ConfirmationModal.vue";
import { activityTextLimits } from "@/utils/activityTextLimits";
import RosterMissingPlayersCard from "./RosterMissingPlayersCard.vue";
import { useRosterApplicationDetails } from "@/composables/useRosterApplicationDetails";
import RunRemovalScope from "@/components/Groups/Activities/RunRemovalScope.vue";
import type { RosterEditorPage, RosterEditorTab } from "../../../Types/ActivityManagement";

const props = defineProps<RosterEditorPage & { section: RosterEditorTab }>();
const emit = defineEmits<{ reviewRoster: [] }>();

const { t, locale } = useI18n();
const page = usePage();
const toast = useToast();
const partyKeyHeld = ref(false);
const squadKeyHeld = ref(false);
const hoveredPreviewSlotId = ref<number | null>(null);
const draggedSlotId = ref<number | null>(null);
useEventListener('keydown', event => {
    if (event.ctrlKey || event.metaKey || event.altKey || event.isComposing
        || (event.target instanceof Element && event.target.closest('input, textarea, select, [contenteditable="true"]'))) return;
    if (event.key.toLowerCase() === 'p') partyKeyHeld.value = true;
    if (event.key.toLowerCase() === 's') squadKeyHeld.value = !event.shiftKey;
});
useEventListener('keyup', event => {
    if (event.key.toLowerCase() === 'p') partyKeyHeld.value = false;
    if (event.key.toLowerCase() === 's') squadKeyHeld.value = false;
});
useEventListener('blur', () => { partyKeyHeld.value = false; squadKeyHeld.value = false; });
const workspace = ref<HTMLElement | null>(null);
const choiceWarnings = ref<InstanceType<typeof RosterChoiceWarnings> | null>(null);
const resetRosterGestures = useRosterPointerGestures(workspace);
watch(() => props.section, resetRosterGestures);
const showQueue = computed(() => props.section === 'assignments');
const queueVisited = ref(showQueue.value);
watch(showQueue, visible => { if (visible) queueVisited.value = true; });
const fallbackLocale = computed(() => String(page.props.locale?.fallback ?? 'en'));
type RosterView = 'party' | 'role' | 'list';
const wallView = ref<RosterView>('party');
const assignmentsView = ref<RosterView>('party');
const rosterView = computed({
	get: () => props.section === 'assignments' ? assignmentsView.value : wallView.value,
	set: (value: RosterView) => {
		if (props.section === 'assignments') assignmentsView.value = value;
		else wallView.value = value;
	},
});
const desktop = useBreakpoints(breakpointsTailwind).greaterOrEqual('xl');
const previewSquad = computed(() => squadKeyHeld.value && props.section !== 'operations');
const previewParties = computed(() => partyKeyHeld.value && !previewSquad.value && (props.section === 'assignments' || (props.section === 'roster' && rosterView.value === 'party')));
const selectedParty = ref<number | null>(null);
async function jumpToParty(firstSlotId: number) {
	selectedParty.value = firstSlotId;
	assignmentsView.value = 'party';
	await nextTick();
	const card = document.getElementById('assignment-party-' + firstSlotId);
	card?.focus({ preventScroll: true });
	card?.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
}
const { numberedSecondaryPartiesEnabled: numberedSecondaryParties } = useRunOverviewPreferences();
const isLoading = ref(true);
const isSlotSwapPending = ref(false);
const pendingSwapSlotIds = ref<number[]>([]);
const isSlotAssignmentPending = ref(false);
const isFillInPending = ref(false);
const cutSlotId = ref<number | null>(null);
const seriesOptionsOpen = ref(false);
const invitationPicker = ref<'automatic' | 'manual' | null>(null);
let offerInvitationsAfterRefresh = false;
const isCompleteModalOpen = ref(false);
const isCompletingActivity = ref(false);
const stageAction = ref<'schedule' | 'publish'>('schedule');
const isStageConfirmOpen = ref(false);
const externalRosterOpen = ref(false);
const isSchedulingActivity = ref(false);
const isPublishingRoster = ref(false);
const isDeleteConfirmOpen = ref(false);
const isDeletingActivity = ref(false);
const isCancelConfirmOpen = ref(false);
const isPartyFinderInfoModalOpen = ref(false);
const isDuplicateModalOpen = ref(false);
const isPublishingPartyFinderInfo = ref(false);
const isMarkingRaidLeaders = ref(false);
const partyFinderInfoErrors = ref<Record<string, string[]>>({});
const pendingMissingUndoIds = ref<number[]>([]);
const dismissingManagementWarningIds = ref<number[]>([]);
const completionErrors = ref<Record<string, string[]>>({});
const assignmentModalVisible = ref(false);
const assignmentModalApplication = ref<QueueApplication | null>(null);
const assignmentModalSlotId = ref<number | null>(null);
const assignmentModalSourceSlotId = ref<number | null>(null);
const assignmentModalMode = ref<'assign' | 'edit'>('assign');
const applicationDetails = useRosterApplicationDetails(() => props.group.slug, () => props.activity.id);
const manualAssignmentModalOpen = ref(false);
const manualAssignmentSlotId = ref<number | null>(null);
const manualAssignmentSourceSlotId = ref<number | null>(null);
const manualAssignmentInitialCharacterId = ref<number | null>(null);
const manualAssignmentCharacters = ref<ManualAssignmentCharacter[]>([]);
const activityData = ref<ActivityDetails | null>(null);
const subscribedManagementChannelName = ref<string | null>(null);
const cancelForm = useForm({
	reason: '',
    include_following: false,
});
const deleteFollowing = ref(false);
const duplicateForm = useForm<DuplicateActivityPayload>({
	title: '',
	starts_at: '',
	status: 'draft',
	copy_roster: false,
	copy_bench: true,
	copy_fill_ins: false,
});

const currentActivity = computed(() => activityData.value);
const squads = provideRosterSquads(() => currentActivity.value, () => previewSquad.value ? draggedSlotId.value ?? hoveredPreviewSlotId.value : null);
const startDragPreview = useRosterDragPreview(previewParties, computed(() => previewSquad.value && draggedSlotId.value !== null && squads.index.value.bySlot.has(draggedSlotId.value)));
const allowTentativeJobs = computed(() => Boolean(currentActivity.value?.uses_group_phantom_compositions
    && ['draft', 'scheduled'].includes(currentActivity.value.status)));
const clock = useMinuteTicker();
const currentStage = computed(() => currentActivity.value
	? rosterEditorStage(currentActivity.value.status, currentActivity.value.starts_at, clock.value)
	: null);
const wall = provideRosterWallComposition(
	() => currentActivity.value?.uses_group_phantom_compositions ? currentActivity.value.roster_summary_presets : [],
	() => currentActivity.value?.slots ?? [],
	() => numberedSecondaryParties.value,
);
const activityTypeName = computed(() => {
	if (!currentActivity.value) {
		return '';
	}

	return localizedValue(currentActivity.value.activity_type?.draft_name, locale.value, fallbackLocale.value)
		|| currentActivity.value.activity_type?.slug
		|| t('groups.activities.cards.unknown_type');
});

const activityTitle = computed(() => currentActivity.value?.title || activityTypeName.value);
const isActivityArchived = computed(() => isArchivedActivityStatus(currentActivity.value?.status));
const canCorrectAttendance = computed(() => Boolean(currentActivity.value) && currentActivity.value?.status !== 'cancelled');
const canOpenApplicationPage = computed(() => Boolean(
	currentActivity.value?.needs_application
	&& !isActivityArchived.value
));
const hasApplicantQueue = computed(() => Boolean(currentActivity.value?.needs_application));
const applicantQueue = ref<InstanceType<typeof ApplicantQueue> | null>(null);
const slotPickerRoster = computed(() => {
    const run = currentActivity.value;
    if (desktop.value || !run?.needs_application || isActivityArchived.value) return null;
    return { slots: run.slots, numbered: numberedSecondaryParties.value, forkedTower: run.uses_group_phantom_compositions,
        locked: isSlotAssignmentPending.value || isSlotSwapPending.value };
});
const canEditActivity = computed(() => !currentActivity.value || !isActivityArchived.value);
const assignedCount = computed(() => currentActivity.value?.slots.filter((slot) => !slot.is_bench && !slot.is_fill_in && slot.assigned_character_id !== null).length ?? 0);
const assignedBenchCount = computed(() => currentActivity.value?.slots.filter((slot) => slot.is_bench && slot.assigned_character_id !== null).length ?? 0);
const assignedFillInCount = computed(() => currentActivity.value?.slots.filter((slot) => slot.is_fill_in && slot.assigned_character_id !== null).length ?? 0);
const fillInPartyOptions = computed<ActivityFillInPartyOption[]>(() => {
	const groups = new Map<string, ActivityFillInPartyOption>();

	for (const slot of [...(currentActivity.value?.slots ?? [])].sort((left, right) => left.sort_order - right.sort_order)) {
		if (slot.is_bench || slot.is_fill_in || groups.has(slot.group_key)) {
			continue;
		}

		groups.set(slot.group_key, {
			key: slot.group_key,
			label: slot.group_label,
		});
	}

	return Array.from(groups.values());
});
const managementWarnings = computed(() => currentActivity.value?.management_warnings ?? []);
const missingAssignments = computed(() => currentActivity.value?.missing_assignments ?? []);
const completedProgression = computed(() => buildActivityCompletionSummary({
	activity: currentActivity.value,
	locale: locale.value,
	fallbackLocale: fallbackLocale.value,
	t,
}));
const cancellationAlertDescription = computed(() => (
	currentActivity.value?.cancellation_reason
		|| t('groups.activities.management.cancelled_alert.description')
));
const assignmentModalOpen = computed({
	get: () => assignmentModalVisible.value,
	set: (value: boolean) => {
		if (!value) {
			closeAssignmentModal();
		}
	},
});
const assignmentModalSlot = computed(() => {
	if (!currentActivity.value || assignmentModalSlotId.value === null) {
		return null;
	}

	return currentActivity.value.slots.find((slot) => slot.id === assignmentModalSlotId.value) ?? null;
});
const manualAssignmentModalSlot = computed(() => {
	if (!currentActivity.value || manualAssignmentSlotId.value === null) {
		return null;
	}

	return currentActivity.value.slots.find((slot) => slot.id === manualAssignmentSlotId.value) ?? null;
});
const lockManualAssignmentCharacter = computed(() => Boolean(
	manualAssignmentModalSlot.value?.assigned_character_id
	&& manualAssignmentModalSlot.value.assignment_source === 'manual',
));
const managementChannelName = computed(() => `groups.${props.group.id}.activities.${props.activity.id}.management`);

const openPartyFinderInfoModal = () => {
	partyFinderInfoErrors.value = {};
	isPartyFinderInfoModalOpen.value = true;
};

const openDuplicateModal = () => {
	duplicateForm.clearErrors();
	isDuplicateModalOpen.value = true;
};

const duplicateActivity = (payload: DuplicateActivityPayload) => {
	if (!currentActivity.value || duplicateForm.processing) {
		return;
	}

	Object.assign(duplicateForm, payload);

	duplicateForm.post(route('groups.dashboard.activities.duplicate', {
		group: props.group.slug,
		activity: currentActivity.value.id,
	}), {
		preserveScroll: false,
		onSuccess: () => {
			isDuplicateModalOpen.value = false;
			toast.add({
				title: t('groups.activities.management.duplicate.success_title'),
				description: t('groups.activities.management.duplicate.success_description'),
				color: 'success',
				icon: 'i-lucide-copy-check',
			});
		},
	});
};

const publishPartyFinderInfo = async (payload: { character_name: string, world: string, password: string }) => {
	if (!currentActivity.value || isPublishingPartyFinderInfo.value) {
		return;
	}

	isPublishingPartyFinderInfo.value = true;
	partyFinderInfoErrors.value = {};

	try {
		const response = await axios.post(route('groups.dashboard.activities.party-finder-info.store', {
			group: props.group.slug,
			activity: currentActivity.value.id,
		}), payload);

		activityData.value = {
			...currentActivity.value,
			party_finder_info: response.data?.data ?? null,
		};
		isPartyFinderInfoModalOpen.value = false;
		toast.add({
			title: t('party_finder.publish.success_title'),
			description: t('party_finder.publish.success_description'),
			color: 'success',
			icon: 'i-lucide-send',
		});
	} catch (error: any) {
		partyFinderInfoErrors.value = error?.response?.data?.errors ?? {};

		toast.add({
			title: t('party_finder.publish.error_title'),
			description: error?.response?.data?.message ?? t('party_finder.publish.error_description'),
			color: 'error',
			icon: 'i-lucide-circle-alert',
		});
	} finally {
		isPublishingPartyFinderInfo.value = false;
	}
};

const findSlotById = (slotId: number | null | undefined) => (
	slotId === null || slotId === undefined || !currentActivity.value
		? null
		: currentActivity.value.slots.find((slot) => slot.id === slotId) ?? null
);

const handleSlotStateConflict = async (error: any) => {
	if (error?.response?.status !== 409) {
		return false;
	}

	toast.add({
		title: t('general.error'),
		description: error?.response?.data?.message ?? t('groups.activities.management.messages.slot_changed'),
		color: 'warning',
		icon: 'i-lucide-triangle-alert',
	});

	await fetchManagementData();

	return true;
};

const firstValidationErrorMessage = (error: any): string | null => {
	const errors = error?.response?.data?.errors;

	if (!errors || typeof errors !== 'object') {
		return null;
	}

	for (const value of Object.values(errors)) {
		if (Array.isArray(value) && typeof value[0] === 'string' && value[0].length > 0) {
			return value[0];
		}
	}

	return null;
};

const goToOverviewPage = () => {
	if (!currentActivity.value) {
		return;
	}

	router.get(route('groups.activities.overview', {
		group: props.group.slug,
		activity: currentActivity.value.id,
	}));
};

const goToEditPage = () => {
	router.get(route('groups.dashboard.activities.edit', {
		group: props.group.slug,
		activity: props.activity.id,
	}));
};

const cancelActivity = () => {
	if (!currentActivity.value) {
		return;
	}

    cancelForm.include_following = false;
	isCancelConfirmOpen.value = true;
};

const deleteActivity = () => {
	if (!currentActivity.value) {
		return;
	}

    deleteFollowing.value = false;
	isDeleteConfirmOpen.value = true;
};

const scheduleActivity = () => {
	if (!currentActivity.value) {
		return;
	}

	stageAction.value = 'schedule';
	isStageConfirmOpen.value = true;
};

const confirmScheduleActivity = () => {
	if (!currentActivity.value || isSchedulingActivity.value) {
		return;
	}

	isSchedulingActivity.value = true;
	router.post(route('groups.dashboard.activities.schedule', {
		group: props.group.slug,
		activity: props.activity.id,
	}), {}, {
		onSuccess: () => {
			isStageConfirmOpen.value = false;
			void fetchManagementData();
		},
		onFinish: () => {
			isSchedulingActivity.value = false;
		},
	});
};

const confirmCancelActivity = () => {
	if (!currentActivity.value || cancelForm.processing) {
		return;
	}

	return new Promise<boolean>((resolve) => {
		cancelForm.post(route('groups.dashboard.activities.cancel', {
			group: props.group.slug,
			activity: props.activity.id,
		}), {
			onSuccess: () => {
				isCancelConfirmOpen.value = false;
				cancelForm.reset();
				cancelForm.clearErrors();
				void fetchManagementData();
				resolve(true);
			},
			onError: () => {
				resolve(false);
			},
		});
	});
};

const confirmDeleteActivity = () => {
	if (!currentActivity.value || isDeletingActivity.value) {
		return;
	}

	isDeletingActivity.value = true;
	router.delete(route('groups.dashboard.activities.destroy', {
		group: props.group.slug,
		activity: props.activity.id,
	}), {
        data: { include_following: deleteFollowing.value },
		onFinish: () => {
			isDeletingActivity.value = false;
		},
	});
};

const completeActivity = () => {
	if (!currentActivity.value) {
		return;
	}

	completionErrors.value = {};
	isCompleteModalOpen.value = true;
};

const confirmCompleteActivity = async (payload: RunCompletionPayload) => {
	if (!currentActivity.value || isCompletingActivity.value) {
		return;
	}

	isCompletingActivity.value = true;
	completionErrors.value = {};

	try {
		await axios.post(route('groups.dashboard.activities.complete', {
			group: props.group.slug,
			activity: props.activity.id,
		}), payload);

		isCompleteModalOpen.value = false;
		offerInvitationsAfterRefresh = true;
		await fetchManagementData();
	} catch (error: any) {
		completionErrors.value = error?.response?.data?.errors ?? {};
		if (completionErrors.value.attendance?.length) await fetchManagementData();

		toast.add({
			title: t('general.error'),
			description: error?.response?.data?.message ?? t('groups.activities.management.messages.complete_failed'),
			color: 'error',
			icon: 'i-lucide-octagon-alert',
		});
	} finally {
		isCompletingActivity.value = false;
	}
};

const publishRoster = () => {
	if (!currentActivity.value) {
		return;
	}

    if (currentActivity.value.external_signup_url) {
        externalRosterOpen.value = true;
        return;
    }
	stageAction.value = 'publish';
	isStageConfirmOpen.value = true;
};

const confirmPublishRoster = () => {
	if (!currentActivity.value || isPublishingRoster.value) {
		return;
	}

	isPublishingRoster.value = true;
	router.post(route('groups.dashboard.activities.publish-roster', {
		group: props.group.slug,
		activity: props.activity.id,
	}), {}, {
		onSuccess: () => {
			isStageConfirmOpen.value = false;
			void fetchManagementData();
		},
		onError: errors => {
            toast.add({ title: t('general.error'), description: errors.roster ?? Object.values(errors)[0], color: 'error' });
        },
		onFinish: () => {
			isPublishingRoster.value = false;
		},
	});
};

const activityApplicationRouteParams = computed(() => {
	if (!currentActivity.value) {
		return null;
	}

	return {
		group: props.group.slug,
		activity: currentActivity.value.id,
	};
});

const exportRoster = () => {
	if (!currentActivity.value) {
		return;
	}

	window.location.href = route('groups.dashboard.activities.export-roster', {
		group: props.group.slug,
		activity: currentActivity.value.id,
	});
};

const goToApplicationPage = () => {
	if (canOpenApplicationPage.value && activityApplicationRouteParams.value) {
		router.get(route('groups.activities.application', activityApplicationRouteParams.value));
	}
};

const copyApplicationLink = async () => {
	if (!activityApplicationRouteParams.value || !canOpenApplicationPage.value) {
		return;
	}

	await navigator.clipboard.writeText(`${window.location.origin}${route('groups.activities.application', activityApplicationRouteParams.value, false)}`);

	toast.add({
		title: t('general.success'),
		description: t('groups.activities.management.overview.application_link_copied'),
		color: 'success',
		icon: 'i-lucide-copy-check',
	});
};

const fetchManagementData = async () => {
	isLoading.value = true;

	try {
		const response = await axios.get(route('groups.dashboard.activities.management-data', {
			group: props.group.slug,
			activity: props.activity.id,
		}));

		activityData.value = response.data?.activity ?? null;
		if (offerInvitationsAfterRefresh && activityData.value?.status === 'complete') {
			offerInvitationsAfterRefresh = false;
			if (activityData.value.can_invite_attendees && !invitationPicker.value) invitationPicker.value = 'automatic';
		}
	} catch (error) {
		console.error(error);
		activityData.value = null;
	} finally {
		isLoading.value = false;
	}
};

const dismissManagementWarning = async (warning: ActivityManagementWarning) => {
	if (!currentActivity.value || dismissingManagementWarningIds.value.includes(warning.id)) {
		return;
	}

	dismissingManagementWarningIds.value = [...dismissingManagementWarningIds.value, warning.id];

	try {
		await axios.delete(route('groups.dashboard.activities.management-warnings.destroy', {
			group: props.group.slug,
			activity: currentActivity.value.id,
			managementWarning: warning.id,
		}));

		applyManagementPatch({
			remove_management_warning_ids: [warning.id],
		});

		toast.add({
			title: t('groups.activities.management.management_warnings.dismissed'),
			color: 'success',
			icon: 'i-lucide-check',
		});
	} catch (error: any) {
		toast.add({
			title: t('groups.activities.management.management_warnings.dismiss_failed'),
			description: error?.response?.data?.message,
			color: 'error',
			icon: 'i-lucide-triangle-alert',
		});
	} finally {
		dismissingManagementWarningIds.value = dismissingManagementWarningIds.value.filter(id => id !== warning.id);
	}
};

const dispatchQueueSyncEvent = (
	syncApplicationIds: number[] = [],
	removeApplicationIds: number[] = [],
	options: {
		invalidate?: boolean
		reason?: string | null
		newApplicationCount?: number
		newApplicationIds?: number[]
		updatedApplicationNames?: string[]
		withdrawnApplicationNames?: string[]
	} = {},
) => {
	if (
		syncApplicationIds.length === 0
		&& removeApplicationIds.length === 0
		&& !options.invalidate
		&& !options.newApplicationCount
		&& (options.updatedApplicationNames ?? []).length === 0
		&& (options.withdrawnApplicationNames ?? []).length === 0
	) {
		return;
	}

	window.dispatchEvent(new CustomEvent('fullparty:activity-management-queue-sync', {
		detail: {
			syncApplicationIds,
			removeApplicationIds,
			invalidate: options.invalidate ?? false,
			reason: options.reason ?? null,
			newApplicationCount: options.newApplicationCount ?? 0,
			newApplicationIds: options.newApplicationIds ?? [],
			updatedApplicationNames: options.updatedApplicationNames ?? [],
			withdrawnApplicationNames: options.withdrawnApplicationNames ?? [],
		},
	}));
};

const numericIdsFromResponse = (value: unknown): number[] => {
	if (!Array.isArray(value)) {
		return [];
	}

	return value
		.map((id) => Number(id))
		.filter((id) => Number.isInteger(id));
};

const removeMissingAssignmentsFromResponse = (error: any) => {
	const removeMissingAssignmentIds = numericIdsFromResponse(error?.response?.data?.remove_missing_assignment_ids);

	if (removeMissingAssignmentIds.length === 0 || !currentActivity.value) {
		return;
	}

	const removeMissingAssignmentIdSet = new Set(removeMissingAssignmentIds);

	activityData.value = {
		...currentActivity.value,
		missing_assignments: currentActivity.value.missing_assignments.filter((entry) => !removeMissingAssignmentIdSet.has(entry.id)),
	};
};

const applyManagementPatch = (patch: ActivityManagementPatch) => {
	if (patch.type === 'reload') {
		void fetchManagementData();
		return;
	}

	if (!currentActivity.value) {
		return;
	}

	const updatedSlotsById = new Map((patch.updated_slots ?? []).map((slot) => [slot.id, slot]));
	const managementWarningsById = new Map(currentActivity.value.management_warnings.map((warning) => [warning.id, warning]));

	for (const warning of patch.upsert_management_warnings ?? []) {
		managementWarningsById.set(warning.id, warning);
	}

	for (const warningId of patch.remove_management_warning_ids ?? []) {
		managementWarningsById.delete(warningId);
	}

	const removedSlotIds = new Set(patch.removed_slot_ids ?? []);

	for (const removedSlotId of removedSlotIds) {
		updatedSlotsById.delete(removedSlotId);
	}

	const updatedCompositionHintsBySlotId = new Map((patch.updated_slot_composition_hints ?? []).map(update => [update.slot_id, update]));
	const upsertMissingAssignmentsById = new Map((patch.upsert_missing_assignments ?? []).map((assignment) => [assignment.id, assignment]));
	const removeMissingAssignmentIds = new Set(patch.remove_missing_assignment_ids ?? []);
	const nextMissingAssignments = currentActivity.value.missing_assignments
		.filter((assignment) => !removeMissingAssignmentIds.has(assignment.id))
		.map((assignment) => upsertMissingAssignmentsById.get(assignment.id) ?? assignment);

	for (const assignment of upsertMissingAssignmentsById.values()) {
		if (!nextMissingAssignments.some((entry) => entry.id === assignment.id)) {
			nextMissingAssignments.unshift(assignment);
		}
	}

	const nextSlots = updatedSlotsById.size > 0 || removedSlotIds.size > 0 || updatedCompositionHintsBySlotId.size > 0
		? [
			...currentActivity.value.slots.filter((slot) => !removedSlotIds.has(slot.id)).map((slot) => {
				const updatedSlot = updatedSlotsById.get(slot.id);

				if (updatedSlot) {
					updatedSlotsById.delete(slot.id);
					return updatedSlot;
				}

				const compositionHints = updatedCompositionHintsBySlotId.get(slot.id);

				return compositionHints ? { ...slot, composition_hints: compositionHints.composition_hints, shift_drop_positions: compositionHints.shift_drop_positions, shift_drop_class_roles: compositionHints.shift_drop_class_roles } : slot;
			}),
			...updatedSlotsById.values(),
		].sort((left, right) => left.sort_order - right.sort_order)
		: currentActivity.value.slots;

	activityData.value = {
		...currentActivity.value,
		pending_application_count: patch.pending_application_count ?? currentActivity.value.pending_application_count,
		squad_members: updateSquadMembers(currentActivity.value.squad_members ?? [], patch.squad_member_change),
		management_warnings: Array.from(managementWarningsById.values())
			.sort((left, right) => (right.occurred_at ?? '').localeCompare(left.occurred_at ?? '')),
		slots: nextSlots,
		missing_assignments: nextMissingAssignments,
	};

	dispatchQueueSyncEvent(
		patch.queue_application_sync_ids ?? [],
		patch.queue_application_remove_ids ?? [],
		{
			invalidate: patch.queue_invalidate ?? false,
			reason: patch.queue_change_reason ?? null,
			newApplicationCount: patch.queue_new_application_count ?? 0,
			newApplicationIds: patch.queue_new_application_ids ?? [],
			updatedApplicationNames: patch.queue_updated_application_names ?? [],
			withdrawnApplicationNames: patch.queue_withdrawn_application_names ?? [],
		},
	);
};

const createFillInSlot = async (sourceSlotId: number | null = null) => {
	if (!currentActivity.value || isActivityArchived.value || isFillInPending.value || isSlotSwapPending.value || isSlotAssignmentPending.value) {
		return;
	}

	isFillInPending.value = true;

	try {
		const response = await axios.post(route("groups.dashboard.activities.fill-ins.store", {
			group: props.group.slug,
			activity: props.activity.id,
		}));

		const updatedSlots = Array.isArray(response.data?.slots) ? response.data.slots as ActivitySlot[] : [];
		const createdSlot = response.data?.slot as ActivitySlot | null | undefined;

		if (updatedSlots.length > 0) {
			applyManagementPatch({ updated_slots: updatedSlots });
		}

		if (createdSlot && sourceSlotId !== null) {
			await openAssignmentModalFromSlot(createdSlot.id, sourceSlotId);
		} else if (createdSlot) {
			await openManualAssignmentModalForSlot(createdSlot.id);
		}
	} catch (error: any) {
		toast.add({
			title: t("general.error"),
			description: firstValidationErrorMessage(error)
				?? error?.response?.data?.message
				?? t("groups.activities.management.messages.fill_in_create_failed"),
			color: "error",
			icon: "i-lucide-octagon-alert",
		});
	} finally {
		isFillInPending.value = false;
	}
};

const subscribeToManagementChannel = () => {
	const echo = (window as Window & {
		Echo?: {
			private: (channelName: string) => { listen: (eventName: string, callback: (payload: { patch?: ActivityManagementPatch }) => void) => void }
			leave?: (channelName: string) => void
		}
	}).Echo;

	if (!echo) {
		return;
	}

	const channelName = managementChannelName.value;

	if (subscribedManagementChannelName.value === channelName) {
		return;
	}

	if (subscribedManagementChannelName.value && echo.leave) {
		echo.leave(subscribedManagementChannelName.value);
	}

	echo.private(channelName)
		.listen('.activity.management.updated', (payload: { patch?: ActivityManagementPatch }) => {
			if (payload.patch) {
				applyManagementPatch(payload.patch);
			}
		});

	subscribedManagementChannelName.value = channelName;
};

const clearCutSlot = () => {
	cutSlotId.value = null;
};

const cutSlot = (slotId: number) => {
	if (isActivityArchived.value || isSlotSwapPending.value || isSlotAssignmentPending.value) {
		return;
	}

	const slot = findSlotById(slotId);

	if (!slot?.assigned_character_id) {
		return;
	}

	cutSlotId.value = slotId;
};

const handleSlotSwap = async (payload: RosterMove, selection?: RosterDropSelection) => {
	if (!currentActivity.value || isActivityArchived.value || isSlotSwapPending.value || isSlotAssignmentPending.value) {
		return false;
	}

	const sourceSlot = currentActivity.value.slots.find((slot) => slot.id === payload.sourceSlotId);
	const targetSlot = currentActivity.value.slots.find((slot) => slot.id === payload.targetSlotId);

	if (!sourceSlot || !targetSlot) {
		return false;
	}

	if (sourceSlot.is_fill_in && targetSlot.is_bench && !targetSlot.assigned_character_id) {
		await moveSlotToBench(sourceSlot.id, targetSlot.id);
		return false;
	}

	if (sourceSlot.is_fill_in && !targetSlot.is_fill_in && !targetSlot.assigned_character_id) {
		await openAssignmentModalFromSlot(targetSlot.id, sourceSlot.id);
		return false;
	}

	if (targetSlot.is_fill_in && sourceSlot.assigned_character_id && !targetSlot.assigned_character_id) {
		await openAssignmentModalFromSlot(targetSlot.id, sourceSlot.id);
		return false;
	}

	if (sourceSlot.slot_kind !== targetSlot.slot_kind && targetSlot.assigned_character_id) {
		return false;
	}

	if (sourceSlot.is_bench && !targetSlot.is_bench) {
		await openAssignmentModalFromSlot(targetSlot.id, sourceSlot.id);
		return false;
	}

	isSlotSwapPending.value = true;
	pendingSwapSlotIds.value = [payload.sourceSlotId, payload.targetSlotId];

	try {
		const response = await axios.post(route('groups.dashboard.activities.slot-swaps.store', {
			group: props.group.slug,
			activity: props.activity.id,
		}), {
			source_slot_id: payload.sourceSlotId,
			target_slot_id: payload.targetSlotId,
			expected_source_slot_state_token: selection?.sourceToken ?? sourceSlot.state_token,
			expected_target_slot_state_token: selection?.targetToken ?? targetSlot.state_token,
			reselection: selection?.mode,
			raid_position: selection?.position,
			character_class_id: selection?.classId,
		});

		const updatedSlots = response.data?.slots ?? [];

		if (updatedSlots.length > 0) {
			const updatedSlotsById = new Map(updatedSlots.map((slot: ActivitySlot) => [slot.id, slot]));

			activityData.value = {
				...currentActivity.value,
				slots: currentActivity.value.slots.map((slot) => updatedSlotsById.get(slot.id) ?? slot),
			};
		}

		if (cutSlotId.value !== null && [payload.sourceSlotId, payload.targetSlotId].includes(cutSlotId.value)) {
			clearCutSlot();
		}

		return true;
	} catch (error: any) {
		if (await handleSlotStateConflict(error)) {
			return false;
		}

		toast.add({
			title: t('general.error'),
			description: error?.response?.data?.errors?.character_class_id?.[0] ?? error?.response?.data?.errors?.raid_position?.[0] ?? t('groups.activities.management.messages.swap_failed'),
			color: 'error',
			icon: 'i-lucide-octagon-alert',
		});

		return false;
	} finally {
		isSlotSwapPending.value = false;
		pendingSwapSlotIds.value = [];
	}
};

const { menu: positionMenu, drop: dropRosterSlot, shortcut: editFromHover, select: selectDropOption, back: previousDropStep, skip: skipDropStep, cancel: closePositionMenu } = useRosterDropReselection(
	() => currentActivity.value,
	handleSlotSwap,
	async (slot, selection) => {
		if (isActivityArchived.value || isSlotAssignmentPending.value || isSlotSwapPending.value) return false;
		isSlotAssignmentPending.value = true;
		pendingSwapSlotIds.value = [slot.id];
		try {
			const { data } = await axios.patch(route('groups.dashboard.activities.slot-assignments.reselect', {
				group: props.group.slug, activity: props.activity.id, slot: slot.id,
			}), {
				expected_slot_state_token: slot.state_token, reselection: selection.mode,
				raid_position: selection.position, character_class_id: selection.classId, phantom_job_id: selection.phantomJobId,
			});
			applyManagementPatch(data);
			return true;
		} catch (error) {
			if (!await handleSlotStateConflict(error)) {
				toast.add({ title: t('general.error'), description: axios.isAxiosError(error) ? error.response?.data?.message : undefined, color: 'error' });
			}
			return false;
		} finally {
			isSlotAssignmentPending.value = false;
			pendingSwapSlotIds.value = [];
		}
	},
	async (slotId, signal) => (await axios.get(route('groups.dashboard.activities.slot-assignments.class-progress', {
		group: props.group.slug, activity: props.activity.id, slot: slotId,
	}), { signal })).data,
	(slotId, characterId, mismatch, seatGroup) => choiceWarnings.value?.show(slotId, characterId, mismatch, seatGroup),
);
watch(() => props.section, closePositionMenu);

const pasteCutSlotToSlot = async (targetSlotId: number) => {
	const sourceSlotId = cutSlotId.value;

	if (sourceSlotId === null || isActivityArchived.value || isSlotSwapPending.value || isSlotAssignmentPending.value) {
		return;
	}

	const sourceSlot = findSlotById(sourceSlotId);
	const targetSlot = findSlotById(targetSlotId);

	if (!sourceSlot?.assigned_character_id) {
		clearCutSlot();
		return;
	}

	if (!targetSlot || sourceSlot.id === targetSlot.id) {
		return;
	}

	const didPaste = await handleSlotSwap({
		sourceSlotId: sourceSlot.id,
		targetSlotId: targetSlot.id,
	});

	if (didPaste) {
		clearCutSlot();
	}
};

const openAssignmentModal = (payload: { slotId: number, application: QueueApplication }) => {
	if (!currentActivity.value || isActivityArchived.value || isSlotSwapPending.value || isSlotAssignmentPending.value) {
		return;
	}

	const targetSlot = currentActivity.value.slots.find((slot) => slot.id === payload.slotId);

	if (!targetSlot) {
		return;
	}

	if (targetSlot.is_bench) {
		void handleAssignApplicantToSlot({
			applicationId: payload.application.id,
			slotId: payload.slotId,
			fieldValues: {},
		});
		return;
	}

	resetAssignmentModalState();
	assignmentModalMode.value = 'assign';
	assignmentModalSlotId.value = payload.slotId;
	assignmentModalSourceSlotId.value = null;
	assignmentModalApplication.value = payload.application;
	assignmentModalVisible.value = true;
};

const closeAssignmentModal = () => {
	assignmentModalVisible.value = false;
};

const resetAssignmentModalState = () => {
	assignmentModalMode.value = 'assign';
	assignmentModalSlotId.value = null;
	assignmentModalSourceSlotId.value = null;
	assignmentModalApplication.value = null;
};

const resetManualAssignmentModalState = () => {
	manualAssignmentSlotId.value = null;
	manualAssignmentSourceSlotId.value = null;
	manualAssignmentInitialCharacterId.value = null;
	manualAssignmentCharacters.value = [];
};

const closeManualAssignmentModal = () => {
	manualAssignmentModalOpen.value = false;
};

const fetchSlotAssignmentContext = async (slotId: number) => {
	if (!currentActivity.value) {
		return null;
	}

	const response = await axios.get(route('groups.dashboard.activities.slot-assignments.context', {
		group: props.group.slug,
		activity: props.activity.id,
		slot: slotId,
	}));

	return response.data?.application ?? null;
};

const openSlotApplicationDetails = async (slotId: number) => {
	if (!currentActivity.value || isSlotAssignmentPending.value || isSlotSwapPending.value) {
		return;
	}

	try {
		if (findSlotById(slotId)?.application_review_required) {
			await clearApplicationWarning(slotId);
		}

		applicationDetails.show(await fetchSlotAssignmentContext(slotId));
	} catch (error) {
		console.error(error);
		toast.add({
			title: t('general.error'),
			description: t('groups.activities.management.messages.load_slot_assignment_failed'),
			color: 'error',
			icon: 'i-lucide-octagon-alert',
		});
	}
};

const fetchManualAssignmentOptions = async (slotId: number, sourceSlotId?: number | null) => {
	const response = await axios.get(route('groups.dashboard.activities.slot-manual-assignment-options.show', {
		group: props.group.slug,
		activity: props.activity.id,
		slot: slotId,
	}), {
		params: sourceSlotId ? { source_slot_id: sourceSlotId } : undefined,
	});

	return response.data?.characters ?? [];
};

const openManualAssignmentModalForSlot = async (
	slotId: number,
	options: {
		sourceSlotId?: number | null
		initialCharacterId?: number | null
	} = {},
) => {
	if (!currentActivity.value || isActivityArchived.value || isSlotSwapPending.value || isSlotAssignmentPending.value) {
		return;
	}

	try {
		resetManualAssignmentModalState();
		manualAssignmentCharacters.value = await fetchManualAssignmentOptions(slotId, options.sourceSlotId);
		manualAssignmentSlotId.value = slotId;
		manualAssignmentSourceSlotId.value = options.sourceSlotId ?? null;
		manualAssignmentInitialCharacterId.value = options.initialCharacterId ?? null;
		manualAssignmentModalOpen.value = true;
	} catch (error) {
		console.error(error);
		toast.add({
			title: t('general.error'),
			description: t('groups.activities.management.messages.load_manual_assignment_failed'),
			color: 'error',
			icon: 'i-lucide-octagon-alert',
		});
	}
};

const openAssignmentModalFromSlot = async (targetSlotId: number, sourceSlotId: number) => {
	if (!currentActivity.value || isActivityArchived.value || isSlotSwapPending.value || isSlotAssignmentPending.value) {
		return;
	}

	const sourceSlot = currentActivity.value.slots.find((slot) => slot.id === sourceSlotId);

	if (sourceSlot?.assignment_source === 'manual' && sourceSlot.assigned_character_id) {
		await openManualAssignmentModalForSlot(targetSlotId, {
			sourceSlotId,
			initialCharacterId: sourceSlot.assigned_character_id,
		});
		return;
	}

	try {
		resetAssignmentModalState();
		const application = await fetchSlotAssignmentContext(sourceSlotId);

		if (!application) {
			return;
		}

		assignmentModalMode.value = 'assign';
		assignmentModalSlotId.value = targetSlotId;
		assignmentModalSourceSlotId.value = sourceSlotId;
		assignmentModalApplication.value = application;
		assignmentModalVisible.value = true;
	} catch (error) {
		console.error(error);
		toast.add({
			title: t('general.error'),
			description: t('groups.activities.management.messages.prepare_move_failed'),
			color: 'error',
			icon: 'i-lucide-octagon-alert',
		});
	}
};

const openSlotEditModal = async (slotId: number) => {
	if (!currentActivity.value || isActivityArchived.value || isSlotSwapPending.value || isSlotAssignmentPending.value) {
		return;
	}

	const slot = currentActivity.value.slots.find((entry) => entry.id === slotId);

	if (!slot?.assigned_character_id) {
		await openManualAssignmentModalForSlot(slotId);
		return;
	}

	if (slot.is_bench) {
		if (slot.assignment_source === 'manual') {
			await openManualAssignmentModalForSlot(slotId, {
				initialCharacterId: slot.assigned_character_id,
			});
		}

		return;
	}

	if (slot.assignment_source === 'manual') {
		await openManualAssignmentModalForSlot(slotId, {
			initialCharacterId: slot.assigned_character_id,
		});
		return;
	}

	try {
		resetAssignmentModalState();
		assignmentModalMode.value = 'edit';
		assignmentModalSlotId.value = slotId;
		assignmentModalSourceSlotId.value = null;
		assignmentModalApplication.value = await fetchSlotAssignmentContext(slotId);
		assignmentModalVisible.value = true;
	} catch (error) {
		console.error(error);
		toast.add({
			title: t('general.error'),
			description: t('groups.activities.management.messages.load_slot_assignment_failed'),
			color: 'error',
			icon: 'i-lucide-octagon-alert',
		});
	}
};

const handleSlotReturnedToQueue = (event: Event) => {
	const customEvent = event as CustomEvent<{
		slot?: ActivitySlot | null
		removedSlotIds?: number[]
		pendingApplicationCount?: number
	}>;
	const updatedSlot = customEvent.detail?.slot;
	const removedSlotIds = new Set(customEvent.detail?.removedSlotIds ?? []);
	const pendingApplicationCount = customEvent.detail?.pendingApplicationCount;

	if (!currentActivity.value || (!updatedSlot && removedSlotIds.size === 0)) {
		return;
	}

	activityData.value = {
		...currentActivity.value,
		pending_application_count: typeof pendingApplicationCount === 'number'
			? pendingApplicationCount
			: currentActivity.value.pending_application_count,
		slots: currentActivity.value.slots
			.filter((slot) => !removedSlotIds.has(slot.id))
			.map((slot) => updatedSlot && slot.id === updatedSlot.id ? updatedSlot : slot),
	};
};

const handleApplicationDeclined = (event: Event) => {
	const customEvent = event as CustomEvent<{
		applicationId: number
		pendingApplicationCount?: number
	}>;
	const pendingApplicationCount = customEvent.detail?.pendingApplicationCount;

	if (!currentActivity.value || typeof pendingApplicationCount !== 'number') {
		return;
	}

	activityData.value = {
		...currentActivity.value,
		pending_application_count: pendingApplicationCount,
		squad_members: updateSquadMembers(currentActivity.value.squad_members ?? [], { application_id: customEvent.detail.applicationId, squad_id: null }),
	};
};

const returnSlotToQueue = async (slotId: number) => {
	if (!currentActivity.value || isActivityArchived.value || isSlotAssignmentPending.value || isSlotSwapPending.value) {
		return;
	}

	isSlotAssignmentPending.value = true;
	pendingSwapSlotIds.value = [slotId];

	try {
		const slot = findSlotById(slotId);

		if (!slot) {
			return;
		}

		const response = await axios.post(route('groups.dashboard.activities.slot-unassignments.store', {
			group: props.group.slug,
			activity: props.activity.id,
			slot: slotId,
		}), {
			expected_slot_state_token: slot.state_token,
		});

		const updatedSlot = response.data?.slot ?? null;
		const restoredApplication = response.data?.application ?? null;
		const pendingApplicationCount = response.data?.pending_application_count;
		const removedSlotIds = new Set<number>(response.data?.removed_slot_ids ?? []);

		if (updatedSlot || removedSlotIds.size > 0) {
			activityData.value = {
				...currentActivity.value,
				pending_application_count: typeof pendingApplicationCount === 'number'
					? pendingApplicationCount
					: currentActivity.value.pending_application_count + (restoredApplication ? 1 : 0),
				slots: currentActivity.value.slots
					.filter((slot) => !removedSlotIds.has(slot.id))
					.map((slot) => updatedSlot && slot.id === updatedSlot.id ? updatedSlot : slot),
			};
		}

		if (restoredApplication) {
			window.dispatchEvent(new CustomEvent('fullparty:activity-application-returned', {
				detail: {
					application: restoredApplication,
				},
			}));
		}
	} catch (error: any) {
		console.error(error);

		if (await handleSlotStateConflict(error)) {
			return;
		}

		toast.add({
			title: t('general.error'),
			description: t('groups.activities.management.messages.slot_unassign_failed'),
			color: 'error',
			icon: 'i-lucide-octagon-alert',
		});
	} finally {
		isSlotAssignmentPending.value = false;
		pendingSwapSlotIds.value = [];
	}
};

const clearApplicationWarning = async (slotId: number) => {
	if (!currentActivity.value || isActivityArchived.value || isSlotAssignmentPending.value || isSlotSwapPending.value) {
		return;
	}

	const slot = findSlotById(slotId);

	if (!slot || !slot.application_review_required) {
		return;
	}

	isSlotAssignmentPending.value = true;
	pendingSwapSlotIds.value = [slotId];

	try {
		const response = await axios.post(route('groups.dashboard.activities.slot-application-review-warnings.clear', {
			group: props.group.slug,
			activity: props.activity.id,
			slot: slotId,
		}), {
			expected_slot_state_token: slot.state_token,
		});

		const updatedSlot = response.data?.slot ?? null;
		const pendingApplicationCount = response.data?.pending_application_count;
		const removedQueueApplicationIds = numericIdsFromResponse(response.data?.queue_application_remove_ids);

		if (updatedSlot) {
			activityData.value = {
				...currentActivity.value,
				pending_application_count: typeof pendingApplicationCount === 'number'
					? pendingApplicationCount
					: currentActivity.value.pending_application_count,
				slots: currentActivity.value.slots.map((slot) => slot.id === updatedSlot.id ? updatedSlot : slot),
			};
		}

		dispatchQueueSyncEvent([], removedQueueApplicationIds);
	} catch (error: any) {
		console.error(error);

		if (await handleSlotStateConflict(error)) {
			return;
		}

		toast.add({
			title: t('general.error'),
			description: error?.response?.data?.message ?? t('groups.activities.management.messages.clear_application_warning_failed'),
			color: 'error',
			icon: 'i-lucide-octagon-alert',
		});
	} finally {
		isSlotAssignmentPending.value = false;
		pendingSwapSlotIds.value = [];
	}
};

const moveSlotToBench = async (slotId: number, targetBenchSlotId: number | null = null) => {
	if (!currentActivity.value || isActivityArchived.value || isSlotAssignmentPending.value || isSlotSwapPending.value) {
		return;
	}

	const sourceSlot = currentActivity.value.slots.find((slot) => slot.id === slotId);
	const targetBenchSlot = targetBenchSlotId === null
		? currentActivity.value.slots.find((slot) => slot.is_bench && slot.assigned_character_id === null)
		: currentActivity.value.slots.find((slot) => slot.id === targetBenchSlotId && slot.is_bench && slot.assigned_character_id === null);

	if (!sourceSlot || sourceSlot.is_bench || !targetBenchSlot) {
		return;
	}

	if (sourceSlot.assignment_source === 'manual' && sourceSlot.assigned_character_id) {
		await handleAssignCharacterToSlot({
			characterId: sourceSlot.assigned_character_id,
			slotId: targetBenchSlot.id,
			fieldValues: {},
			sourceSlotId: sourceSlot.id,
		});

		return;
	}

	const application = await fetchSlotAssignmentContext(sourceSlot.id);

	if (!application) {
		return;
	}

	await handleAssignApplicantToSlot({
		applicationId: application.id,
		slotId: targetBenchSlot.id,
		fieldValues: {},
		sourceSlotId: sourceSlot.id,
	});
};

const moveSlotToFillIn = async (slotId: number) => {
	if (!currentActivity.value || isActivityArchived.value || isFillInPending.value || isSlotAssignmentPending.value || isSlotSwapPending.value) {
		return;
	}

	const sourceSlot = currentActivity.value.slots.find((slot) => slot.id === slotId);

	if (!sourceSlot || !sourceSlot.is_bench || !sourceSlot.assigned_character_id) {
		return;
	}

	await createFillInSlot(sourceSlot.id);
};

const checkInSlot = async (slotId: number) => {
	await updateSlotAttendance(slotId, 'check_in');
};

const markSlotLate = async (slotId: number) => {
	await updateSlotAttendance(slotId, 'late');
};

const markSlotHost = async (slotId: number) => {
	await updateSlotDesignation(slotId, 'host');
};

const markSlotRaidLeader = async (slotId: number) => {
	await updateSlotDesignation(slotId, 'raid_leader');
};

const markGroupStaffRaidLeaders = async () => {
	if (!currentActivity.value || isActivityArchived.value || isSlotAssignmentPending.value || isSlotSwapPending.value) {
		return;
	}

	isMarkingRaidLeaders.value = true;
	isSlotAssignmentPending.value = true;

	try {
		const response = await axios.post(route('groups.dashboard.activities.raid-leaders.mark-group-staff', {
			group: props.group.slug,
			activity: props.activity.id,
		}));

		const updatedSlots = Array.isArray(response.data?.slots) ? response.data.slots as ActivitySlot[] : [];

		if (updatedSlots.length > 0 && currentActivity.value) {
			const updatedSlotsById = new Map(updatedSlots.map((updatedSlot) => [updatedSlot.id, updatedSlot]));

			activityData.value = {
				...currentActivity.value,
				slots: currentActivity.value.slots.map((slot) => updatedSlotsById.get(slot.id) ?? slot),
			};
		}

		toast.add({
			title: t(updatedSlots.length > 0
				? 'groups.activities.management.messages.raid_leaders_marked'
				: 'groups.activities.management.messages.no_raid_leaders_to_mark'),
			color: updatedSlots.length > 0 ? 'success' : 'neutral',
			icon: updatedSlots.length > 0 ? 'i-lucide-crown' : 'i-lucide-info',
		});
	} catch (error: any) {
		toast.add({
			title: t('groups.activities.management.messages.warning_title'),
			description: error?.response?.data?.message ?? t('groups.activities.management.messages.mark_raid_leaders_failed'),
			color: 'error',
			icon: 'i-lucide-octagon-alert',
		});
	} finally {
		isMarkingRaidLeaders.value = false;
		isSlotAssignmentPending.value = false;
	}
};

const updateSlotAttendance = async (slotId: number, mode: 'check_in' | 'late') => {
	if (!currentActivity.value || !canCorrectAttendance.value || isSlotAssignmentPending.value || isSlotSwapPending.value) {
		return;
	}

	const slot = currentActivity.value.slots.find((entry) => entry.id === slotId);

	if (!slot || !slot.assigned_character_id || slot.is_bench) {
		return;
	}

	isSlotAssignmentPending.value = true;
	pendingSwapSlotIds.value = [slotId];

	try {
		const response = await axios.post(route(
			mode === 'late'
				? 'groups.dashboard.activities.slot-checkins.late'
				: ['checked_in', 'late'].includes(slot.attendance_status ?? '')
				? 'groups.dashboard.activities.slot-checkins.undo'
				: 'groups.dashboard.activities.slot-checkins.store',
			{
				group: props.group.slug,
				activity: props.activity.id,
				slot: slotId,
			},
		), {
			expected_slot_state_token: slot.state_token,
		});

		const updatedSlot = response.data?.slot ?? null;

		if (updatedSlot) {
			activityData.value = {
				...currentActivity.value,
				slots: currentActivity.value.slots.map((slot) => slot.id === updatedSlot.id ? updatedSlot : slot),
			};
		}
	} catch (error: any) {
		console.error(error);

		if (await handleSlotStateConflict(error)) {
			return;
		}

		toast.add({
			title: t('general.error'),
			description: mode === 'late'
				? t('groups.activities.management.messages.mark_late_failed')
				: ['checked_in', 'late'].includes(slot.attendance_status ?? '')
				? t('groups.activities.management.messages.undo_check_in_failed')
				: t('groups.activities.management.messages.check_in_failed'),
			color: 'error',
			icon: 'i-lucide-octagon-alert',
		});
	} finally {
		isSlotAssignmentPending.value = false;
		pendingSwapSlotIds.value = [];
	}
};

const updateSlotDesignation = async (slotId: number, designation: SlotDesignation) => {
	if (!currentActivity.value || isActivityArchived.value || isSlotAssignmentPending.value || isSlotSwapPending.value) {
		return;
	}

	const slot = currentActivity.value.slots.find((entry) => entry.id === slotId);

	if (!slot || !slot.assigned_character_id || slot.is_bench || (slot.is_fill_in && designation !== 'raid_leader')) {
		return;
	}

	isSlotAssignmentPending.value = true;
	pendingSwapSlotIds.value = [slotId];

	try {
		const response = await axios.post(route('groups.dashboard.activities.slot-designations.store', {
			group: props.group.slug,
			activity: props.activity.id,
			slot: slotId,
		}), {
			designation,
			expected_slot_state_token: slot.state_token,
		});

		const updatedSlots = Array.isArray(response.data?.slots) ? response.data.slots as ActivitySlot[] : [];

		if (updatedSlots.length > 0 && currentActivity.value) {
			const updatedSlotsById = new Map(updatedSlots.map((updatedSlot) => [updatedSlot.id, updatedSlot]));

			activityData.value = {
				...currentActivity.value,
				slots: currentActivity.value.slots.map((currentSlot) => updatedSlotsById.get(currentSlot.id) ?? currentSlot),
			};
		}
	} catch (error: any) {
		console.error(error);

		if (await handleSlotStateConflict(error)) {
			return;
		}

		toast.add({
			title: t('groups.activities.management.messages.warning_title'),
			description: error?.response?.data?.message ?? t('groups.activities.management.messages.mark_designation_failed'),
			color: 'error',
			icon: 'i-lucide-octagon-alert',
		});
	} finally {
		isSlotAssignmentPending.value = false;
		pendingSwapSlotIds.value = [];
	}
};

const checkInGroup = async (groupKey: string) => {
	if (!currentActivity.value || !canCorrectAttendance.value || isSlotAssignmentPending.value || isSlotSwapPending.value) {
		return;
	}

	const targetSlotIds = currentActivity.value.slots
		.filter((slot) => slot.group_key === groupKey && slot.assigned_character_id !== null && slot.attendance_status !== 'checked_in')
		.map((slot) => slot.id);

	if (targetSlotIds.length === 0) {
		return;
	}

	isSlotAssignmentPending.value = true;
	pendingSwapSlotIds.value = targetSlotIds;

	try {
		const expectedSlotStateTokens = Object.fromEntries(
			currentActivity.value.slots
				.filter((slot) => slot.group_key === groupKey && slot.assigned_character_id !== null && slot.attendance_status !== 'checked_in')
				.map((slot) => [slot.id, slot.state_token]),
		);

		const response = await axios.post(route('groups.dashboard.activities.slot-group-checkins.store', {
			group: props.group.slug,
			activity: props.activity.id,
		}), {
			group_key: groupKey,
			expected_slot_state_tokens: expectedSlotStateTokens,
		});

		const updatedSlots = response.data?.slots ?? [];

		if (updatedSlots.length > 0) {
			const updatedSlotsById = new Map(updatedSlots.map((slot: ActivitySlot) => [slot.id, slot]));

			activityData.value = {
				...currentActivity.value,
				slots: currentActivity.value.slots.map((slot) => updatedSlotsById.get(slot.id) ?? slot),
			};
		}
	} catch (error: any) {
		console.error(error);

		if (await handleSlotStateConflict(error)) {
			return;
		}

		toast.add({
			title: t('general.error'),
			description: t('groups.activities.management.messages.check_in_group_failed'),
			color: 'error',
			icon: 'i-lucide-octagon-alert',
		});
	} finally {
		isSlotAssignmentPending.value = false;
		pendingSwapSlotIds.value = [];
	}
};

const markSlotMissing = async (slotId: number) => {
	if (!currentActivity.value || !canCorrectAttendance.value || isSlotAssignmentPending.value || isSlotSwapPending.value) {
		return;
	}

	isSlotAssignmentPending.value = true;
	pendingSwapSlotIds.value = [slotId];

	try {
		const slot = findSlotById(slotId);

		if (!slot) {
			return;
		}

		const response = await axios.post(route('groups.dashboard.activities.slot-missing.store', {
			group: props.group.slug,
			activity: props.activity.id,
			slot: slotId,
		}), {
			expected_slot_state_token: slot.state_token,
		});

		const updatedSlot = response.data?.slot ?? null;
		const missingAssignment = response.data?.missing_assignment ?? null;

		if (updatedSlot) {
			activityData.value = {
				...currentActivity.value,
				slots: currentActivity.value.slots.map((slot) => slot.id === updatedSlot.id ? updatedSlot : slot),
				missing_assignments: missingAssignment
					? [missingAssignment, ...currentActivity.value.missing_assignments.filter((entry) => entry.id !== missingAssignment.id)]
					: currentActivity.value.missing_assignments,
			};
		}
	} catch (error: any) {
		console.error(error);

		if (await handleSlotStateConflict(error)) {
			return;
		}

		toast.add({
			title: t('general.error'),
			description: t('groups.activities.management.messages.mark_missing_failed'),
			color: 'error',
			icon: 'i-lucide-octagon-alert',
		});
	} finally {
		isSlotAssignmentPending.value = false;
		pendingSwapSlotIds.value = [];
	}
};

const undoMissingAssignment = async (assignmentId: number) => {
	if (!currentActivity.value || !canCorrectAttendance.value || pendingMissingUndoIds.value.includes(assignmentId)) {
		return;
	}

	pendingMissingUndoIds.value = [...pendingMissingUndoIds.value, assignmentId];

	try {
		const missingAssignment = currentActivity.value.missing_assignments.find((entry) => entry.id === assignmentId);
		const sourceSlot = findSlotById(missingAssignment?.slot_id ?? null);

		const response = await axios.post(route('groups.dashboard.activities.slot-missing.undo', {
			group: props.group.slug,
			activity: props.activity.id,
			assignment: assignmentId,
		}), {
			expected_slot_state_token: sourceSlot?.state_token ?? null,
		});

		const updatedSlots = response.data?.slots ?? [];
		const updatedSlotsById = new Map(updatedSlots.map((slot: ActivitySlot) => [slot.id, slot]));

		activityData.value = {
			...currentActivity.value,
			slots: updatedSlots.length > 0
				? currentActivity.value.slots.map((slot) => updatedSlotsById.get(slot.id) ?? slot)
				: currentActivity.value.slots,
			missing_assignments: currentActivity.value.missing_assignments.filter((entry) => entry.id !== assignmentId),
		};
	} catch (error: any) {
		console.error(error);

		if (await handleSlotStateConflict(error)) {
			return;
		}

		removeMissingAssignmentsFromResponse(error);

		const warningMessage = error?.response?.data?.errors?.assignment?.[0];

		toast.add({
			title: warningMessage ? t('groups.activities.management.messages.warning_title') : t('general.error'),
			description: warningMessage ?? t('groups.activities.management.messages.undo_missing_failed'),
			color: warningMessage ? 'warning' : 'error',
			icon: warningMessage ? 'i-lucide-triangle-alert' : 'i-lucide-octagon-alert',
		});
	} finally {
		pendingMissingUndoIds.value = pendingMissingUndoIds.value.filter((id) => id !== assignmentId);
	}
};

const handleAssignApplicantToSlot = async (payload: {
	applicationId: number
	slotId: number
	fieldValues: Record<string, ActivitySlotFieldSelection>
	ignoreApplicationChoices?: boolean
	filledGroupKey?: string | null
	sourceSlotId?: number | null
}) => {
	if (!currentActivity.value || isActivityArchived.value || isSlotAssignmentPending.value) {
		return;
	}

	const sourceSlotId = payload.sourceSlotId ?? assignmentModalSourceSlotId.value ?? null;

	isSlotAssignmentPending.value = true;
	pendingSwapSlotIds.value = [payload.slotId, ...(sourceSlotId ? [sourceSlotId] : [])];

	try {
		const targetSlot = findSlotById(payload.slotId);
		const sourceSlot = findSlotById(sourceSlotId);

		if (!targetSlot) {
			return;
		}

		const filledGroupKeyPayload = targetSlot.is_fill_in
			? { filled_group_key: payload.filledGroupKey ?? null }
			: {};

		const response = await axios.post(route('groups.dashboard.activities.slot-assignments.store', {
			group: props.group.slug,
			activity: props.activity.id,
			slot: payload.slotId,
		}), {
			application_id: payload.applicationId,
			field_values: assignmentFieldPayload(payload.fieldValues, currentActivity.value.slot_field_definitions),
			ignore_application_choices: payload.ignoreApplicationChoices ?? false,
			...filledGroupKeyPayload,
			source_slot_id: sourceSlotId,
			expected_slot_state_token: targetSlot.state_token,
			expected_source_slot_state_token: sourceSlot?.state_token ?? null,
		});

		const updatedSlots = response.data?.slots ?? [];
		const removedSlotIds = new Set(numericIdsFromResponse(response.data?.removed_slot_ids));
		const pendingApplicationCount = response.data?.pending_application_count;
		const removedQueueApplicationIds = response.data?.queue_application_remove_ids ?? [];
		const restoredQueueApplication = response.data?.restored_queue_application ?? null;

		if (updatedSlots.length > 0 || removedSlotIds.size > 0) {
			const updatedSlotsById = new Map(updatedSlots.map((slot: ActivitySlot) => [slot.id, slot]));

			activityData.value = {
				...currentActivity.value,
				pending_application_count: typeof pendingApplicationCount === 'number'
					? pendingApplicationCount
					: currentActivity.value.pending_application_count,
				slots: currentActivity.value.slots
					.filter((slot) => !removedSlotIds.has(slot.id))
					.map((slot) => updatedSlotsById.get(slot.id) ?? slot),
			};
		}

		for (const applicationId of removedQueueApplicationIds) {
			window.dispatchEvent(new CustomEvent('fullparty:activity-application-assigned', {
				detail: {
					applicationId,
				},
			}));
		}

		if (restoredQueueApplication) {
			window.dispatchEvent(new CustomEvent('fullparty:activity-application-returned', {
				detail: {
					application: restoredQueueApplication,
				},
			}));
		}

		if (sourceSlotId !== null && sourceSlotId === cutSlotId.value) {
			clearCutSlot();
		}

		closeAssignmentModal();
	} catch (error: any) {
		if (await handleSlotStateConflict(error)) {
			closeAssignmentModal();
			return;
		}

		const removedQueueApplicationIds = numericIdsFromResponse(error?.response?.data?.queue_application_remove_ids);
		const pendingApplicationCount = error?.response?.data?.pending_application_count;

		if (typeof pendingApplicationCount === 'number' && currentActivity.value) {
			activityData.value = {
				...currentActivity.value,
				pending_application_count: pendingApplicationCount,
			};
		}

		if (removedQueueApplicationIds.length > 0) {
			dispatchQueueSyncEvent([], removedQueueApplicationIds);

			if (removedQueueApplicationIds.includes(payload.applicationId)) {
				closeAssignmentModal();
			}
		}

		toast.add({
			title: t('general.error'),
			description: firstValidationErrorMessage(error)
				?? error?.response?.data?.message
				?? t('groups.activities.management.messages.assign_failed'),
			color: 'error',
			icon: 'i-lucide-octagon-alert',
		});
	} finally {
		isSlotAssignmentPending.value = false;
		pendingSwapSlotIds.value = [];
	}
};

const handleAssignCharacterToSlot = async (payload: { characterId: number, slotId: number, fieldValues: Record<string, ActivitySlotFieldSelection>, filledGroupKey?: string | null, sourceSlotId?: number | null }) => {
	if (!currentActivity.value || isActivityArchived.value || isSlotAssignmentPending.value) {
		return;
	}

	const sourceSlotId = payload.sourceSlotId ?? manualAssignmentSourceSlotId.value ?? null;

	isSlotAssignmentPending.value = true;
	pendingSwapSlotIds.value = [payload.slotId, ...(sourceSlotId ? [sourceSlotId] : [])];

	try {
		const targetSlot = findSlotById(payload.slotId);
		const sourceSlot = findSlotById(sourceSlotId);

		if (!targetSlot) {
			return;
		}

		const filledGroupKeyPayload = targetSlot.is_fill_in
			? { filled_group_key: payload.filledGroupKey ?? null }
			: {};

		const response = await axios.post(route('groups.dashboard.activities.slot-assignments.store', {
			group: props.group.slug,
			activity: props.activity.id,
			slot: payload.slotId,
		}), {
			character_id: payload.characterId,
			field_values: assignmentFieldPayload(payload.fieldValues, currentActivity.value.slot_field_definitions),
			...filledGroupKeyPayload,
			source_slot_id: sourceSlotId,
			expected_slot_state_token: targetSlot.state_token,
			expected_source_slot_state_token: sourceSlot?.state_token ?? null,
		});

		const updatedSlots = response.data?.slots ?? [];
		const removedSlotIds = new Set(numericIdsFromResponse(response.data?.removed_slot_ids));
		const pendingApplicationCount = response.data?.pending_application_count;

		if (updatedSlots.length > 0 || removedSlotIds.size > 0) {
			const updatedSlotsById = new Map(updatedSlots.map((slot: ActivitySlot) => [slot.id, slot]));

			activityData.value = {
				...currentActivity.value,
				pending_application_count: typeof pendingApplicationCount === 'number'
					? pendingApplicationCount
					: currentActivity.value.pending_application_count,
				slots: currentActivity.value.slots
					.filter((slot) => !removedSlotIds.has(slot.id))
					.map((slot) => updatedSlotsById.get(slot.id) ?? slot),
			};
		}

		if (sourceSlotId !== null && sourceSlotId === cutSlotId.value) {
			clearCutSlot();
		}

		closeManualAssignmentModal();
	} catch (error: any) {
		if (await handleSlotStateConflict(error)) {
			closeManualAssignmentModal();
			return;
		}

		toast.add({
			title: t('general.error'),
			description: firstValidationErrorMessage(error)
				?? error?.response?.data?.message
				?? t('groups.activities.management.messages.manual_assign_failed'),
			color: 'error',
			icon: 'i-lucide-octagon-alert',
		});
	} finally {
		isSlotAssignmentPending.value = false;
		pendingSwapSlotIds.value = [];
	}
};

onMounted(() => {
	void fetchManagementData();
	subscribeToManagementChannel();
	window.addEventListener('fullparty:activity-slot-returned-to-queue', handleSlotReturnedToQueue as EventListener);
	window.addEventListener('fullparty:activity-application-declined', handleApplicationDeclined as EventListener);
});

onBeforeUnmount(() => {
	const echo = (window as Window & {
		Echo?: {
			leave?: (channelName: string) => void
		}
	}).Echo;

	if (subscribedManagementChannelName.value && echo?.leave) {
		echo.leave(subscribedManagementChannelName.value);
	}

	window.removeEventListener('fullparty:activity-slot-returned-to-queue', handleSlotReturnedToQueue as EventListener);
	window.removeEventListener('fullparty:activity-application-declined', handleApplicationDeclined as EventListener);
});
</script>

<template>
	<div ref="workspace" class="roster-editor w-full dark:[--ui-primary:var(--color-brand-400)]" @dragstart="startDragPreview">
		<RadialMenu :menu="positionMenu" @choose="selectDropOption" @back="previousDropStep" @cancel="skipDropStep" @dismiss="closePositionMenu" />
		<RosterHoverShortcuts v-model:preview-slot-id="hoveredPreviewSlotId" :board="workspace" :slots="currentActivity?.slots" :preview-parties="previewParties" :preview-squad="previewSquad"
            :filter-queue-to-squad="showQueue ? applicantQueue?.filterToSquad : undefined"
            :enabled="!positionMenu && !isActivityArchived && !isSlotSwapPending && !isSlotAssignmentPending" @open="editFromHover" />
		<RosterChoiceWarnings ref="choiceWarnings" :key="section + rosterView" :board="workspace" :slots="currentActivity?.slots" />
		<RosterEditorSkeleton v-if="isLoading && !currentActivity" :group="group" :section="section" />
		<slot v-if="currentActivity" name="header"
			:run="currentActivity" :title="activityTitle" :activity-type="activityTypeName"
			:assigned="assignedCount" :stage="currentStage"
			:schedule="scheduleActivity" :publish="publishRoster" :complete="completeActivity"
			:open-overview="goToOverviewPage" :open-party-finder="openPartyFinderInfoModal"
		/>

		<UAlert
			v-if="currentActivity?.status === 'cancelled'"
			class="mt-4"
			color="error"
			variant="soft"
			icon="i-lucide-ban"
			:title="t('groups.activities.management.cancelled_alert.title')"
		>
			<template #description>
				<p class="whitespace-pre-wrap text-sm">
					{{ cancellationAlertDescription }}
				</p>
			</template>
		</UAlert>

		<template v-if="section === 'operations' && currentActivity">
			<slot name="operations-preview" :run="currentActivity">
				<RosterOperationsPanel v-if="currentStage" class="mt-4" :group-slug="group.slug" :run="currentActivity" :stage="currentStage" :now="clock" @recurring="seriesOptionsOpen = true"
					:can-open-application="canOpenApplicationPage"
					:can-mark-raid-leaders="!isSlotAssignmentPending && !isSlotSwapPending" :marking-raid-leaders="isMarkingRaidLeaders"
					@edit="goToEditPage" @duplicate="openDuplicateModal" @overview="goToOverviewPage"
					@open-application="goToApplicationPage" @copy-application-link="copyApplicationLink" @export-roster="exportRoster" @invite="invitationPicker = 'manual'"
					@schedule="scheduleActivity" @publish="publishRoster" @complete="completeActivity"
					@delete="deleteActivity" @cancel="cancelActivity" @party-finder="openPartyFinderInfoModal"
					@mark-raid-leaders="markGroupStaffRaidLeaders" />
				<ActivityCompletionSummaryPanel v-if="completedProgression" class="mt-4" :completed-progression="completedProgression" />
			</slot>
		</template>

		<PostRunInvitationsModal v-if="invitationPicker" :open="true" :automatic="invitationPicker === 'automatic'"
			:group-slug="group.slug" :activity-id="activity.id" @update:open="value => { if (!value) invitationPicker = null }" />

		<div v-if="!currentActivity && !isLoading" class="mt-4">
			<UAlert
				color="error"
				variant="soft"
				:title="t('general.error')"
				:description="t('groups.activities.management.messages.load_failed')"
			>
				<template #actions>
					<UButton
						color="error"
						variant="outline"
						size="sm"
						icon="i-lucide-refresh-cw"
						:label="t('groups.activities.management.messages.retry')"
						@click="fetchManagementData"
					/>
				</template>
			</UAlert>
		</div>

		<ActivityManagementWarningsPanel
			v-if="section === 'operations' && currentActivity && managementWarnings.length > 0"
			class="mt-4"
			:warnings="managementWarnings"
			:dismissing-warning-ids="dismissingManagementWarningIds"
			@dismiss="dismissManagementWarning"
		/>

		<RosterWallToolbar :can-manage-series="!!currentActivity?.can_manage_series" @recurring="seriesOptionsOpen = true" v-if="currentActivity && (section === 'roster' || section === 'assignments')"
			v-model:view="rosterView" v-model:numbered="numberedSecondaryParties"
			v-model:preset="wall.selectedKey.value" :presets="wall.items.value"
			:hide-view="section === 'assignments' && !desktop"
			:show-composition="currentActivity.uses_group_phantom_compositions"
			:can-edit="canEditActivity" :can-copy="canOpenApplicationPage"
			:can-mark-raid-leaders="!isActivityArchived && !isSlotAssignmentPending && !isSlotSwapPending"
			:is-marking-raid-leaders="isMarkingRaidLeaders" @mark-raid-leaders="markGroupStaffRaidLeaders"
			@edit="goToEditPage" @copy="copyApplicationLink" @overview="goToOverviewPage" @duplicate="openDuplicateModal" />

		<div
			v-if="currentActivity"
			class="mt-4 grid min-w-0 items-start gap-4"
			:class="{ 'xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]': section === 'assignments' && hasApplicantQueue }"
		>
			<div class="min-w-0">
				<RosterAssignments
					v-if="currentActivity"
					v-show="section === 'roster' || section === 'assignments'"
					alliance-wall :stacked-parties="section === 'assignments'" :desktop="desktop"
                    :preview-parties="previewParties"
                    :hovered-party-slot-id="hoveredPreviewSlotId"
                    v-model:dragged-slot-id="draggedSlotId"
					:forked-tower="currentActivity.uses_group_phantom_compositions" :selected-party="selectedParty" @jump="jumpToParty"
					:view="rosterView"
					:numbered-secondary-parties="numberedSecondaryParties"
					:slots="currentActivity.slots"
					:group-slug="group.slug"
					:activity-id="activity.id"
					:discord-sync-available-from="currentActivity.discord_participant_sync_available_from"
					:composition-class-options="currentActivity.composition_class_options"
					:is-swap-pending="isSlotSwapPending || isSlotAssignmentPending"
					:is-fill-in-pending="isFillInPending"
					:pending-swap-slot-ids="pendingSwapSlotIds"
					:cut-slot-id="cutSlotId"
					:can-return-to-queue="!isActivityArchived"
					:can-mark-missing="canCorrectAttendance"
					:can-check-in="canCorrectAttendance"
					@swap-slots="dropRosterSlot"
					@cut-slot="cutSlot"
					@paste-cut-slot="pasteCutSlotToSlot"
					@clear-cut-slot="clearCutSlot"
					@assign-application-to-slot="openAssignmentModal"
					@click-slot="openSlotEditModal"
					@view-application="openSlotApplicationDetails"
					@return-slot-to-queue="returnSlotToQueue"
					@clear-application-warning="clearApplicationWarning"
					@move-slot-to-bench="moveSlotToBench"
					@move-slot-to-fill-in="moveSlotToFillIn"
					@mark-slot-missing="markSlotMissing"
					@check-in-slot="checkInSlot"
					@mark-slot-late="markSlotLate"
					@mark-slot-host="markSlotHost"
					@mark-slot-raid-leader="markSlotRaidLeader"
					@mark-slot-designation="updateSlotDesignation"
					@check-in-group="checkInGroup"
					@create-fill-in-slot="createFillInSlot"
					@slots-updated="applyManagementPatch({ updated_slots: $event })"
				/>

				<div v-if="(section === 'roster' || section === 'assignments') && wall.missingGroups.value.length"
					class="mt-4 grid gap-2 rounded-xl border border-error/30 bg-error/5 p-3">
					<h3 class="text-sm font-semibold text-highlighted">{{ t('groups.activities.overview.board.composition.missing') }}</h3>
					<div v-for="group in wall.missingGroups.value" :key="group.key" class="flex flex-wrap items-center gap-2">
						<span class="text-xs font-medium">{{ group.label }}</span>
						<UBadge v-for="row in group.requirements" :key="row.key" color="error" variant="subtle" class="rounded-md">
							<img v-if="row.itemIconUrl" :src="row.itemIconUrl" alt="" class="size-4 object-contain" />
							{{ row.itemLabel }} {{ row.currentCount }}/{{ row.targetCount }}
						</UBadge>
					</div>
				</div>
				<RosterMissingPlayersCard
					v-if="currentActivity && (section === 'roster' || (section === 'operations' && missingAssignments.length > 0))"
					class="mt-4"
					:entries="missingAssignments" :fallback-locale="fallbackLocale"
					:can-restore="canCorrectAttendance" :pending-ids="pendingMissingUndoIds"
					@restore="undoMissingAssignment"
				/>
			</div>

			<div
				v-if="hasApplicantQueue && queueVisited"
				v-show="showQueue"
				class="w-full min-w-0 self-start"
				:class="{ 'xl:sticky xl:top-[calc(var(--ui-header-height,4rem)+1rem)]': section === 'assignments' }"
			>
				<div class="w-full min-w-0">
					<ApplicantQueue
                        ref="applicantQueue"
						in-editor
						:slot-picker-roster="slotPickerRoster"
						@assign="openAssignmentModal"
						:group-slug="group.slug"
						:activity-id="activity.id"
						:activity-status="currentActivity?.status"
						:initial-pending-application-count="currentActivity?.pending_application_count"
					/>
				</div>
			</div>
		</div>

		<AssignApplicantToSlotModal
            :allow-tentative-jobs="allowTentativeJobs"
			slideover
			v-model:open="assignmentModalOpen"
			:slot="assignmentModalSlot"
			:application="assignmentModalApplication"
			:slot-field-definitions="currentActivity?.slot_field_definitions ?? []"
			:fill-in-party-options="fillInPartyOptions"
			:numbered-secondary-parties="numberedSecondaryParties"
			:mode="assignmentModalMode"
			:is-submitting="isSlotAssignmentPending"
			@confirm="handleAssignApplicantToSlot"
		/>

		<ApplicantQueueDetailsModal
			in-editor
			:slot-picker-roster="slotPickerRoster"
			@assign="openAssignmentModal"
			:open="applicationDetails.open.value"
			:group-slug="group.slug"
			:activity-id="activity.id"
			:fflogs-zone-id="currentActivity?.fflogs_zone_id ?? null"
			:application="applicationDetails.application.value"
			@update:open="value => { if (!value) applicationDetails.close() }"
			@refreshed="applicationDetails.show"
			@declined="id => dispatchQueueSyncEvent([], [id])"
		/>

		<ManualAssignCharacterToSlotModal
            :allow-tentative-jobs="allowTentativeJobs"
			slideover
			v-model:open="manualAssignmentModalOpen"
			:slot="manualAssignmentModalSlot"
			:characters="manualAssignmentCharacters"
			:slot-field-definitions="currentActivity?.slot_field_definitions ?? []"
			:fill-in-party-options="fillInPartyOptions"
			:numbered-secondary-parties="numberedSecondaryParties"
			:is-submitting="isSlotAssignmentPending"
			:initial-character-id="manualAssignmentInitialCharacterId"
			:lock-character="lockManualAssignmentCharacter"
			@confirm="handleAssignCharacterToSlot"
		/>

        <RecurringRunOptionsModal v-if="seriesOptionsOpen && currentActivity" v-model:open="seriesOptionsOpen"
            :group-slug="group.slug" :activity-id="currentActivity.id" @saved="fetchManagementData()" />

        <ExternalRosterModal v-if="externalRosterOpen && currentActivity" :group-slug="group.slug" :activity="currentActivity"
            @close="externalRosterOpen = false" @saved="externalRosterOpen = false; fetchManagementData()" />

		<CompleteActivityModal
			:activity-name="activityTypeName"
			v-if="currentActivity"
			v-model:open="isCompleteModalOpen"
			:slots="currentActivity.slots"
			:reload-roster="fetchManagementData"
			@review-roster="emit('reviewRoster')"
			:report-source="{ group: group.slug, activity: activity.id }"
            :external="!!currentActivity?.external_signup_url"
			:is-submitting="isCompletingActivity"
			:can-use-fflogs-completion="currentActivity?.can_use_fflogs_completion ?? false"
			:prog-points="currentActivity?.prog_points ?? []"
			:progress-milestones="currentActivity?.progress_milestones ?? []"
			:errors="completionErrors"
			@confirm="confirmCompleteActivity"
		/>

		<RunStageConfirmationModal
			v-if="currentActivity"
			v-model:open="isStageConfirmOpen"
			:action="stageAction"
			:run="currentActivity"
			:pending="isSchedulingActivity || isPublishingRoster"
			@confirm="stageAction === 'schedule' ? confirmScheduleActivity() : confirmPublishRoster()"
		/>

		<PartyFinderInfoModal
			v-if="currentActivity"
			v-model:open="isPartyFinderInfoModalOpen"
			:group-slug="group.slug"
			:activity-id="currentActivity.id"
			:info="currentActivity?.party_finder_info ?? null"
			:pending="isPublishingPartyFinderInfo"
			:errors="partyFinderInfoErrors"
			@submit="publishPartyFinderInfo"
		/>

		<DuplicateActivityModal
			v-if="currentActivity"
			v-model:open="isDuplicateModalOpen"
			:source-title="activityTitle"
            :external="!!currentActivity.external_signup_url"
			:source-starts-at="currentActivity.starts_at"
			:main-assignment-count="assignedCount"
			:bench-assignment-count="assignedBenchCount"
			:fill-in-assignment-count="assignedFillInCount"
			:pending="duplicateForm.processing"
			:errors="duplicateForm.errors"
			@submit="duplicateActivity"
		/>

		<ConfirmationModal
			v-model:open="isDeleteConfirmOpen"
			:title="t('groups.activities.management.delete_activity_modal.title')"
			description=""
			severity="error"
			:warning-text="t('groups.activities.management.delete_activity_modal.body')"
			:confirm-label="t('groups.activities.management.delete_activity_modal.confirm')"
			:confirm-loading="isDeletingActivity"
			confirm-icon="i-lucide-trash-2"
			:on-confirm="() => {
				confirmDeleteActivity();
			}"
        >
            <template v-if="currentActivity?.can_stop_series" #options>
                <RunRemovalScope v-model="deleteFollowing" deleting />
            </template>
        </ConfirmationModal>

		<ConfirmationModal
			v-model:open="isCancelConfirmOpen"
			:title="t('groups.activities.management.cancel_activity_modal.title')"
			description=""
			severity="error"
			:warning-text="t('groups.activities.management.cancel_activity_modal.body')"
			:confirm-label="t('groups.activities.management.cancel_activity_modal.confirm')"
			:confirm-loading="cancelForm.processing"
			confirm-icon="i-lucide-ban"
			:input="{
				label: t('groups.activities.management.cancel_activity_modal.reason_label'),
				help: t('groups.activities.management.cancel_activity_modal.reason_description'),
				placeholder: t('groups.activities.management.cancel_activity_modal.reason_placeholder'),
				error: cancelForm.errors.reason,
				initialValue: cancelForm.reason,
				rows: 4,
				maxlength: activityTextLimits.cancelReason,
			}"
			:on-confirm="({ inputValue }) => {
				cancelForm.reason = inputValue;
				return confirmCancelActivity();
			}"
			@close="(confirmed) => {
				if (!confirmed) {
					cancelForm.reset();
					cancelForm.clearErrors();
				}
			}"
        >
            <template v-if="currentActivity?.can_stop_series" #options>
                <RunRemovalScope v-model="cancelForm.include_following" />
            </template>
        </ConfirmationModal>
	</div>
</template>

<style scoped>
.roster-editor {
    --party-preview-outline: var(--ui-success);
    --party-preview-overlay: rgb(0 0 0 / 65%);
    --squad-preview-filter: brightness(.5);
}
:where(.light) .roster-editor {
    --party-preview-outline: var(--color-emerald-700);
    --party-preview-overlay: color-mix(in srgb, var(--ui-bg-elevation-2) 64%, transparent);
    --squad-preview-filter: saturate(.18) opacity(.46);
}
.roster-editor :deep(.roster-squad-muted) { filter: var(--squad-preview-filter); }
.roster-editor :deep(:is([data-roster-cell], [data-summary-seat])) { touch-action: manipulation; }
.roster-editor :deep([data-party-preview="available"] > .party-slots),
.roster-editor :deep([data-party-preview="dimmed"]) { position: relative; isolation: isolate; }
.roster-editor :deep([data-party-preview="available"] > .party-slots::after),
.roster-editor :deep([data-party-preview="dimmed"]::after) {
    content: '';
    position: absolute;
    inset: 0;
    z-index: 4;
    border-radius: inherit;
    pointer-events: none;
}
.roster-editor :deep([data-party-preview="available"] > .party-slots::after) {
    inset: -2px;
    border: 2px solid var(--party-preview-outline);
    border-radius: .625rem;
}
.roster-editor :deep([data-party-preview="dimmed"]::after) { background: var(--party-preview-overlay); }
.roster-editor :deep([data-roster-holding]) { position: relative; }
.roster-editor :deep([data-roster-holding])::before,
.roster-editor :deep([data-roster-holding])::after {
    content: '';
    position: absolute;
    inset: 0;
    z-index: 1;
    pointer-events: none;
    border-radius: inherit;
}
.roster-editor :deep([data-roster-holding])::before {
    background: color-mix(in srgb, var(--ui-primary) 24%, transparent);
    animation: roster-hold-fill var(--roster-hold-duration) linear both;
}
.roster-editor :deep([data-roster-holding])::after {
    box-shadow: inset 0 0 0 2px var(--ui-primary);
    animation: roster-hold-border var(--roster-hold-duration) linear both;
}
@keyframes roster-hold-fill {
    from { clip-path: inset(100% 0 0 0); }
    to { clip-path: inset(0); }
}
@keyframes roster-hold-border {
    from { opacity: .25; }
    to { opacity: 1; }
}
@media (prefers-reduced-motion: reduce) {
    .roster-editor :deep([data-roster-holding])::before { background: color-mix(in srgb, var(--ui-primary) 12%, transparent); }
}
/* During a hold the drag loop can still scroll to an offscreen slot at the edge. */
:global(html:has([data-roster-party-dialog][open])),
:global(html:has(.roster-editor[data-touch-dragging])),
:global(body:has(.roster-editor[data-touch-dragging])) {
    overflow: hidden;
    overscroll-behavior: none;
}
.roster-editor[data-touch-dragging] :deep(.alliance-wall) {
    overflow-x: hidden;
    overscroll-behavior: none;
    scroll-snap-type: none;
}
@media (any-pointer: coarse) {
    .roster-editor :deep(:is([data-roster-cell], [data-queue-applicant], [data-summary-seat])) { user-select: none; -webkit-touch-callout: none; }
}
</style>
