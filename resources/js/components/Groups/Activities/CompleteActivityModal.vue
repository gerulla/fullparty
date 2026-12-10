<script setup lang="ts">
import type { ActivityProgressMilestone, CompletionAttendanceSlot, CompletionReportSource, CompletionReportPreview, RunCompletionPayload } from "@/Types/ActivityManagement";
import type { ActivityProgressPoint } from "@/Types/ActivityCore";
import axios from "axios";
import { computed, reactive, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import { useCompletionProgress } from "@/composables/useCompletionProgress";
import RunProgressTimeline from "./RunProgressTimeline.vue";
import { activityTextLimits } from "@/utils/activityTextLimits";
import RunConfirmationDetails from "./RunConfirmationDetails.vue";

const props = defineProps<{
	open: boolean
	activityName?: string
	reportSource: CompletionReportSource
	slots: CompletionAttendanceSlot[]
	reloadRoster?: () => Promise<void>
	isSubmitting: boolean
	canUseFflogsCompletion: boolean
    external?: boolean
	progPoints: ActivityProgressPoint[]
	progressMilestones: ActivityProgressMilestone[]
	errors?: Record<string, string[] | undefined>
}>();

const emit = defineEmits<{
	'update:open': [value: boolean]
	reviewRoster: []
	confirm: [payload: RunCompletionPayload]
}>();

const { t } = useI18n();

type CompletionStep = 'warning' | 'attendance' | 'method' | 'fflogs_link' | 'fflogs_review' | 'manual' | 'confirm';
const step = ref<CompletionStep>('warning');
const isCheckingIn = ref(false);
const attendanceReviewed = ref(false);
const attendanceError = ref('');
const attendanceCopy = 'groups.activities.management.complete_activity_modal.attendance.';
const attendanceGuideUrl = '/images/roster/attendance-guide.gif';
const pendingAttendance = computed(() => {
	if ('sample' in props.reportSource && attendanceReviewed.value) return [];
	return props.slots.filter(slot => slot.assigned_character_id !== null && !slot.is_bench
		&& (slot.attendance_status === 'assigned' || slot.attendance_status === null));
});
const isFetchingFflogsPreview = ref(false);
const fflogsPreviewError = ref<string | null>(null);
const fflogsPreviewMeta = ref<{ report_code?: string | null, report_title?: string | null } | null>(null);
const missingProgressConfirmationVisible = ref(false);

const state = reactive({
	progressEntryMode: 'manual' as 'manual' | 'fflogs',
	progressLinkUrl: '',
	progressNotes: '',
});

const { draft, rows, summary: progressSummary, errors: milestoneErrors, missingFields, reset: resetProgress,
	seedMissing, selectPoint, update, applyReport, validate } = useCompletionProgress(
	() => props.progPoints, () => props.progressMilestones, () => state.progressEntryMode,
);
const hasProgressMilestones = computed(() => rows.value.length > 0);
const completionDetails = computed(() => {
	const copy = 'groups.activities.management.confirmation.';
	return [
		{ icon: 'i-lucide-user-round-check', title: t(copy + 'attendance'), description: t(props.external ? 'external_runs.credit' : copy + 'attendance_help') },
		{ icon: 'i-lucide-lock-keyhole', title: t(copy + 'archive'), description: t(copy + (hasProgressMilestones.value ? 'archive_progress' : 'archive_only')) },
		{ icon: 'i-lucide-bell', title: t('groups.activities.management.stages.labels.notifications'), description: t(props.external ? 'external_runs.notifications' : 'groups.activities.management.stages.complete.notice') },
	];
});
const steps = computed(() => {
	const items: CompletionStep[] = ['warning'];
	if (pendingAttendance.value.length || (attendanceReviewed.value && hasProgressMilestones.value) || step.value === 'attendance') items.push('attendance');
	if (hasProgressMilestones.value) {
		items.push('method');
		if (state.progressEntryMode === 'fflogs') items.push('fflogs_link', 'fflogs_review');
		else items.push('manual');
		items.push('confirm');
	}
	return items;
});
const stepIndex = computed(() => steps.value.indexOf(step.value));
const editingProgress = computed(() => step.value === 'manual' || step.value === 'fflogs_review');

const stepLabel = computed(() => t('groups.activities.management.complete_activity_modal.steps.' + step.value));
const canGoNext = computed(() => {
	if (step.value === 'manual') return Boolean(draft.value.point);
	return step.value !== 'fflogs_link' || Boolean(state.progressLinkUrl.trim());
});
const canConfirm = computed(() => step.value === 'confirm' || (step.value === 'warning' && !hasProgressMilestones.value && !pendingAttendance.value.length));
const busy = computed(() => props.isSubmitting || isFetchingFflogsPreview.value || isCheckingIn.value);

const resetState = () => {
	step.value = 'warning';
	attendanceReviewed.value = false;
	attendanceError.value = '';
	state.progressEntryMode = props.canUseFflogsCompletion ? 'fflogs' : 'manual';
	state.progressLinkUrl = 'sample' in props.reportSource ? 'https://www.fflogs.com/reports/preview' : '';
	state.progressNotes = '';
	resetProgress();
	fflogsPreviewError.value = null;
	fflogsPreviewMeta.value = null;
	missingProgressConfirmationVisible.value = false;
};

watch(() => props.open, (isOpen) => {
	if (isOpen) {
		resetState();
	}
}, { immediate: true });

watch(() => props.errors?.attendance, errors => {
	if (props.open && errors?.length) {
		attendanceError.value = errors[0];
		step.value = 'attendance';
	}
});

watch(() => pendingAttendance.value.length, count => {
	if (!count && step.value === 'attendance' && !isCheckingIn.value) {
		step.value = hasProgressMilestones.value ? 'method' : 'warning';
	}
});

watch(rows, () => {
	if (props.open) {
		seedMissing();
	}
}, { immediate: true });

watch([() => draft.value.point, () => draft.value.values], () => {
	missingProgressConfirmationVisible.value = false;
}, { deep: true });

const close = () => {
	emit('update:open', false);
};

const errorFor = (key: string) => props.errors?.[key]?.[0] ?? null;

const fetchFflogsPreview = async () => {
	if (!state.progressLinkUrl.trim() || isFetchingFflogsPreview.value) {
		return false;
	}

	isFetchingFflogsPreview.value = true;
	fflogsPreviewError.value = null;
	fflogsPreviewMeta.value = null;

	try {
		const source = props.reportSource;
		const preview = 'sample' in source ? source.sample : (await axios.post<{ preview: CompletionReportPreview | null }>(
			route('groups.dashboard.activities.fflogs-completion-preview', source),
			{ progress_link_url: state.progressLinkUrl.trim() },
		)).data?.preview;

		if (!preview) {
			fflogsPreviewError.value = t('groups.activities.management.complete_activity_modal.fflogs_preview_error');
			return false;
		}

		applyReport(preview);

		fflogsPreviewMeta.value = {
			report_code: preview.report_code ?? null,
			report_title: preview.report_title ?? null,
		};

		return true;
	} catch (error: any) {
		fflogsPreviewError.value = error?.response?.data?.message ?? t('groups.activities.management.complete_activity_modal.fflogs_preview_error');
		return false;
	} finally {
		isFetchingFflogsPreview.value = false;
	}
};

const confirmAttendance = async () => {
	isCheckingIn.value = true;
	attendanceError.value = '';
	try {
		const source = props.reportSource;
		if (!('sample' in source) && pendingAttendance.value.length) {
			await axios.post(route('groups.dashboard.activities.complete.attendance', source), {
				expected_slot_state_tokens: Object.fromEntries(pendingAttendance.value.map(slot => [slot.id, slot.state_token])),
			});
			await props.reloadRoster?.();
		}
		attendanceReviewed.value = true;
		if (pendingAttendance.value.length) {
			attendanceError.value = t(attendanceCopy + 'changed');
			return;
		}
		if (hasProgressMilestones.value) step.value = 'method';
		else {
			step.value = 'warning';
			submit();
		}
	} catch (error) {
		if (axios.isAxiosError(error) && error.response?.status === 409) {
			await props.reloadRoster?.();
			attendanceError.value = t(attendanceCopy + 'changed');
			if (!pendingAttendance.value.length) step.value = hasProgressMilestones.value ? 'method' : 'warning';
		} else {
			attendanceError.value = t(attendanceCopy + 'failed');
		}
	} finally {
		isCheckingIn.value = false;
	}
};

const next = async () => {
	if (!canGoNext.value || busy.value) return;
	if (step.value === 'attendance') {
		await confirmAttendance();
		return;
	}
	if (step.value === 'fflogs_link' && !await fetchFflogsPreview()) return;
	if (step.value === 'manual' || step.value === 'fflogs_review') {
		if (!validate()) {
			return;
		}

		if (missingFields.value && !missingProgressConfirmationVisible.value) {
			missingProgressConfirmationVisible.value = true;

			return;
		}
	}

	missingProgressConfirmationVisible.value = false;
	const following = steps.value[stepIndex.value + 1];
	step.value = following === 'attendance' && !pendingAttendance.value.length ? 'method' : following;
};

const back = () => {
	missingProgressConfirmationVisible.value = false;
	const previous = steps.value[stepIndex.value - 1];
	step.value = previous === 'attendance' && !pendingAttendance.value.length ? 'warning' : previous;
};

const submit = () => {
	if (pendingAttendance.value.length) {
		step.value = 'attendance';
		return;
	}
	if (hasProgressMilestones.value && !validate()) {
		step.value = state.progressEntryMode === 'fflogs' ? 'fflogs_review' : 'manual';

		return;
	}

	emit('confirm', {
		attendance_reviewed: true,
		progress_entry_mode: hasProgressMilestones.value ? state.progressEntryMode : null,
		progress_link_url: hasProgressMilestones.value && state.progressEntryMode === 'fflogs' && state.progressLinkUrl.trim().length > 0
			? state.progressLinkUrl.trim()
			: null,
		progress_notes: state.progressNotes.trim().length > 0 ? state.progressNotes.trim() : null,
		furthest_progress_key: draft.value.point || null,
		milestones: progressSummary.value.map(result => ({
			milestone_key: result.key, kills: result.kills, best_progress_percent: result.bestProgressPercent,
		})),
	});
};
</script>

<template>
	<UModal
		:open="open"
		:title="t('groups.activities.management.complete_activity_modal.' + (editingProgress ? 'timeline.title' : 'title'))"
		:description="editingProgress ? activityName : undefined"
		:dismissible="!busy"
		:close="!busy"
		:ui="{ content: 'sm:max-w-xl rounded-2xl bg-elevation-1 dark:bg-elevation-2 dark:[--ui-primary:var(--color-brand-400)]', title: 'text-lg font-semibold' }"
		@update:open="emit('update:open', $event)"
	>
		<template #body>
			<div class="flex flex-col gap-5">
				<img v-if="step === 'attendance'" :src="attendanceGuideUrl"
					:alt="t(attendanceCopy + 'gif_alt')" width="444" height="250"
					class="mx-auto block h-auto w-full max-w-[444px] rounded-xl ring-1 ring-default" />
				<div v-if="steps.length > 1" class="space-y-2">
					<div class="flex items-baseline justify-between gap-3">
						<span class="text-sm font-semibold text-highlighted">{{ stepLabel }}</span>
						<span class="text-xs text-muted">{{ t('groups.activities.management.complete_activity_modal.progress', { current: stepIndex + 1, total: steps.length }) }}</span>
					</div>
					<UProgress :model-value="stepIndex + 1" :max="steps.length" :aria-label="stepLabel" size="xs" />
				</div>

				<RunConfirmationDetails v-if="step === 'warning'" :items="completionDetails" />
				<div v-else-if="step === 'attendance'" class="space-y-3">
					<h3 class="text-lg font-semibold text-highlighted" aria-live="polite">
						{{ t(attendanceCopy + 'count', pendingAttendance.length) }}
					</h3>
					<p class="text-sm leading-relaxed text-toned">{{ t(attendanceCopy + 'review') }}</p>
					<UAlert color="warning" variant="subtle" icon="i-lucide-user-round-check" class="rounded-xl"
						:description="t(attendanceCopy + 'continue_help')" />
					<UAlert v-if="attendanceError" color="error" icon="i-lucide-circle-alert" class="rounded-xl" :description="attendanceError" />
				</div>
				<div v-else-if="step === 'method'" class="flex flex-col gap-4">
					<p class="text-sm text-muted">
						{{ t('groups.activities.management.complete_activity_modal.method_help') }}
					</p>

					<div class="grid gap-3 md:grid-cols-2">
						<button
							v-if="canUseFflogsCompletion"
							type="button"
							class="flex flex-col items-start gap-2 rounded-xl border p-4 text-left transition"
							:aria-pressed="state.progressEntryMode === 'fflogs'"
							:class="state.progressEntryMode === 'fflogs'
								? 'border-primary bg-primary/8'
								: 'border-default bg-background hover:border-primary/30'"
							@click="state.progressEntryMode = 'fflogs'"
						>
							<div class="flex items-center gap-2">
								<UIcon name="i-lucide-scroll-text" class="size-4" />
								<p class="font-medium text-toned">
									{{ t('groups.activities.management.complete_activity_modal.methods.fflogs') }}
								</p>
							</div>
							<p class="text-sm text-muted">
								{{ t('groups.activities.management.complete_activity_modal.methods.fflogs_help') }}
							</p>
						</button>

						<button
							type="button"
							class="flex flex-col items-start gap-2 rounded-xl border p-4 text-left transition"
							:aria-pressed="state.progressEntryMode === 'manual'"
							:class="state.progressEntryMode === 'manual'
								? 'border-primary bg-primary/8'
								: 'border-default bg-background hover:border-primary/30'"
							@click="state.progressEntryMode = 'manual'"
						>
							<div class="flex items-center gap-2">
								<UIcon name="i-lucide-pencil-ruler" class="size-4" />
								<p class="font-medium text-toned">
									{{ t('groups.activities.management.complete_activity_modal.methods.manual') }}
								</p>
							</div>
							<p class="text-sm text-muted">
								{{ t('groups.activities.management.complete_activity_modal.methods.manual_help') }}
							</p>
						</button>
					</div>
				</div>

				<div
					v-else-if="step === 'fflogs_link'"
					class="flex flex-col gap-5"
				>
					<div class="rounded-sm border border-default bg-muted/30 px-4 py-4 text-sm text-muted">
						<p>{{ t('groups.activities.management.complete_activity_modal.fflogs_step_help') }}</p>
						<p class="mt-2">{{ t('groups.activities.management.complete_activity_modal.fflogs_step_hint') }}</p>
					</div>

					<UFormField
						:label="t('groups.activities.management.complete_activity_modal.fflogs_link')"
						:error="fflogsPreviewError || errorFor('progress_link_url')"
					>
						<UInput
							v-model="state.progressLinkUrl"
							class="w-full"
							:maxlength="activityTextLimits.progressLinkUrl"
							:placeholder="t('groups.activities.management.complete_activity_modal.fflogs_link_placeholder')"
						/>
					</UFormField>
				</div>

				<div
					v-else-if="step === 'manual' || step === 'fflogs_review'"
					class="flex flex-col gap-5"
				>
					<UAlert
						v-if="state.progressEntryMode === 'fflogs' && fflogsPreviewMeta"
						color="success"
						variant="soft"
						icon="i-lucide-badge-check"
						:title="t('groups.activities.management.complete_activity_modal.fflogs_preview_success')"
						:description="fflogsPreviewMeta.report_title || fflogsPreviewMeta.report_code || ''"
					/>


					<UAlert
						v-if="missingProgressConfirmationVisible"
						color="warning"
						variant="soft"
						icon="i-lucide-triangle-alert"
						:title="t('groups.activities.management.complete_activity_modal.empty_progress_warning_title')"
						:description="t('groups.activities.management.complete_activity_modal.empty_progress_warning_body')"
					/>

					<RunProgressTimeline :rows="rows" :point="draft.point" :values="draft.values" :errors="milestoneErrors"
						:manual="step === 'manual'" @select="selectPoint" @update="update">
						<UFormField :label="t('groups.activities.management.complete_activity_modal.timeline.notes')" :error="errorFor('progress_notes')">
							<UTextarea v-model="state.progressNotes" :rows="3" :ui="{ base: 'rounded-lg' }" class="w-full"
								:maxlength="activityTextLimits.progressNotes"
								:placeholder="t('groups.activities.management.complete_activity_modal.notes_placeholder')" />
						</UFormField>
					</RunProgressTimeline>
					<p v-if="errorFor('furthest_progress_key')" role="alert" class="text-sm text-error">{{ errorFor('furthest_progress_key') }}</p>
				</div>

				<div v-else class="flex flex-col gap-4">
					<UAlert
						color="neutral"
						variant="soft"
						icon="i-lucide-list-checks"
						:title="t('groups.activities.management.complete_activity_modal.confirm_title')"
						:description="t('groups.activities.management.complete_activity_modal.confirm_body')"
					/>

					<div v-if="hasProgressMilestones" class="rounded-sm border border-default bg-background/60 px-4 py-4">
						<div class="grid gap-4 md:grid-cols-2">
							<div>
								<p class="text-xs uppercase text-muted">{{ t('groups.activities.management.complete_activity_modal.method_label') }}</p>
								<p class="mt-1 font-medium text-toned">
									{{ t(`groups.activities.management.complete_activity_modal.methods.${state.progressEntryMode}`) }}
								</p>
							</div>

							<div>
								<p class="text-xs uppercase text-muted">{{ t('groups.activities.management.complete_activity_modal.furthest_progress') }}</p>
								<p class="mt-1 font-medium text-toned">
									{{ rows.find(row => row.key === draft.point)?.label || t('groups.activities.management.complete_activity_modal.none_selected') }}
								</p>
							</div>
						</div>

						<div v-if="state.progressEntryMode === 'fflogs' && state.progressLinkUrl.trim()" class="mt-4">
							<p class="text-xs uppercase text-muted">{{ t('groups.activities.management.complete_activity_modal.fflogs_link') }}</p>
							<p class="mt-1 break-all text-sm text-toned">
								{{ state.progressLinkUrl }}
							</p>
						</div>
					</div>

					<div v-if="hasProgressMilestones" class="flex flex-col gap-2">
						<div
							v-for="item in progressSummary"
							:key="item.key"
							class="flex items-center justify-between rounded-sm border border-default bg-background/60 px-4 py-3"
						>
							<div class="min-w-0">
								<p class="font-medium text-toned">
									{{ item.label }}
								</p>
							</div>

							<div class="text-right text-sm text-toned">
								<p>{{ t('groups.activities.management.complete_activity_modal.' + (item.isCheckpoint ? 'timeline.passes' : 'kills')) }}: {{ item.kills }}</p>
								<p>
									{{ t('groups.activities.management.complete_activity_modal.best_progress_percent') }}:
									{{ item.bestProgressPercent }}%
								</p>
							</div>
						</div>
					</div>

					<div v-if="state.progressNotes.trim()" class="rounded-sm border border-default bg-background/60 px-4 py-4">
						<p class="text-xs uppercase text-muted">{{ t('groups.activities.management.complete_activity_modal.notes') }}</p>
						<p class="mt-2 break-words [overflow-wrap:anywhere] whitespace-pre-wrap text-sm text-toned">
							{{ state.progressNotes }}
						</p>
					</div>
				</div>
			</div>
		</template>

		<template #footer>
			<div class="flex w-full flex-wrap items-center justify-between gap-3">
				<UButton v-if="step === 'attendance'" color="neutral" variant="ghost" class="rounded-lg"
					icon="i-lucide-users" :label="t(attendanceCopy + 'review_roster')" :disabled="busy" @click="close(); emit('reviewRoster')" />
				<UButton
					v-else
					color="neutral"
					variant="ghost"
					:label="step === 'warning' ? t('general.cancel') : t('general.back')"
					class="rounded-lg"
					:disabled="busy"
					@click="step === 'warning' ? close() : back()"
				/>

				<UButton
					v-if="!canConfirm"
					class="rounded-lg"
					color="primary"
					icon="i-lucide-arrow-right"
					trailing
					:label="step === 'attendance' ? t(attendanceCopy + (hasProgressMilestones ? 'check_in_continue' : 'check_in_complete'))
						: (step === 'manual' || step === 'fflogs_review') && !missingProgressConfirmationVisible ? t('groups.activities.management.complete_activity_modal.timeline.review') : t('general.continue')"
					:loading="isFetchingFflogsPreview || isCheckingIn"
					:disabled="!canGoNext"
					@click="next"
				/>
				<UButton
					v-else
					color="success"
					class="rounded-lg"
					icon="i-lucide-flag"
					:label="t('groups.activities.management.complete_activity_modal.confirm')"
					:loading="isSubmitting"
					@click="submit"
				/>
			</div>
		</template>
	</UModal>
</template>
