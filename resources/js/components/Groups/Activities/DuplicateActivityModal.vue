<script setup lang="ts">
import { fromAbsolute, getLocalTimeZone, now, parseDate, today } from "@internationalized/date";
import type { DateValue } from "@internationalized/date";
import { computed, reactive, ref, useId, watch } from "vue";
import { useI18n } from "vue-i18n";
import { activityTextLimits } from "@/utils/activityTextLimits";
import { useRunStartTime } from "@/composables/useRunStartTime";
import { formatCalendarDate, parseTimestamp } from "@/utils/dateTimeFormat";
import type { DuplicateActivityPayload } from "@/Types/ActivityManagement";

const props = defineProps<{
	open: boolean
	sourceTitle: string
    external?: boolean
	sourceStartsAt: string | null
	mainAssignmentCount: number
	benchAssignmentCount: number
	fillInAssignmentCount: number
	pending: boolean
	errors: Record<string, string | undefined>
}>();

const emit = defineEmits<{
	'update:open': [open: boolean]
	submit: [payload: DuplicateActivityPayload]
}>();

const { locale, t } = useI18n();
const utcMinute = ref<string | null>(null);
const { displayTimeZone, displayTimeZoneLabel, startInput, startInstant, invalidLocalTime, setStartInput, timeHint } = useRunStartTime(utcMinute);
const zone = computed(() => displayTimeZone.value ?? getLocalTimeZone());
const day = computed(() => startInput.value.slice(0, 10));
const selectedDate = computed(() => day.value ? parseDate(day.value) : undefined);
const clock = computed({
	get: () => startInput.value.slice(11),
	set: (value: string) => setStartInput(`${day.value}T${value}`),
});
const timeHintId = useId();
const dateCalendarOpen = ref(false);
const form = reactive({
	title: '',
	create_as_planned: false,
	copy_roster: false,
	copy_bench: true,
	copy_fill_ins: false,
});

const canSubmit = computed(() => Boolean(form.title.trim() && startInstant.value));
const assignmentOptions = computed(() => [
	{ key: 'copy_roster', count: props.mainAssignmentCount },
	{ key: 'copy_bench', count: props.benchAssignmentCount },
	{ key: 'copy_fill_ins', count: props.fillInAssignmentCount },
] as const);
const selectedAssignments = computed(() => assignmentOptions.value.reduce(
	(total, option) => total + (form[option.key] ? option.count : 0), 0
));
const targetStatus = computed<'draft' | 'scheduled'>(() => (
	form.create_as_planned ? 'scheduled' : 'draft'
));
const formattedDate = computed(() => day.value
	? formatCalendarDate(locale.value, day.value, { dateStyle: 'medium' })
	: t('groups.activities.management.duplicate.date'));

const suggestedStart = (): Date => {
	const current = now(zone.value);
	const source = parseTimestamp(props.sourceStartsAt);
	if (!source) return current.add({ days: 1 }).set({ hour: 20, minute: 0, second: 0, millisecond: 0 }).toDate();

	const sourceTime = fromAbsolute(source.getTime(), zone.value);
	const nextDay = sourceTime.add({ days: 1 });
	if (nextDay.compare(current) > 0) return nextDay.toDate();

	const next = current.set({ hour: sourceTime.hour, minute: sourceTime.minute, second: 0, millisecond: 0 });
	return (next.compare(current) > 0 ? next : next.add({ days: 1 })).toDate();
};

watch(() => props.open, (open) => {
	if (!open) {
		return;
	}

	utcMinute.value = suggestedStart().toISOString().slice(0, 16);
	invalidLocalTime.value = '';
	dateCalendarOpen.value = false;
	form.title = props.sourceTitle;
	form.create_as_planned = false;
	form.copy_roster = false;
	form.copy_bench = props.benchAssignmentCount > 0;
	form.copy_fill_ins = false;
}, { immediate: true });

const updateDate = (value: DateValue | undefined) => {
	if (!value) {
		return;
	}

	setStartInput(`${value.toString()}T${clock.value}`);
	dateCalendarOpen.value = false;
};

const submit = () => {
	if (!canSubmit.value || !utcMinute.value || props.pending) {
		return;
	}

	emit('submit', {
		title: form.title.trim(),
		starts_at: utcMinute.value,
		status: targetStatus.value,
		copy_roster: form.copy_roster,
		copy_bench: form.copy_bench,
		copy_fill_ins: form.copy_fill_ins,
	});
};
</script>

<template>
	<UModal
		:open="open"
		:title="t('groups.activities.management.duplicate.title')"
		:description="t('groups.activities.management.duplicate.description')"
		:dismissible="!pending"
		:ui="{ content: 'sm:max-w-2xl rounded-sm dark:[--ui-primary:var(--color-brand-400)]' }"
		@update:open="emit('update:open', $event)"
	>
		<template #body>
			<form class="flex flex-col gap-6" @submit.prevent="submit">
				<UFormField
					:label="t('groups.activities.management.duplicate.name')"
					:error="errors.title"
					required
				>
					<UInput
						v-model="form.title"
						size="lg"
						class="w-full"
						:maxlength="activityTextLimits.title"
					/>
				</UFormField>

				<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
					<UFormField
						:label="t('groups.activities.management.duplicate.date')"
						required
					>
						<UPopover v-model:open="dateCalendarOpen" :ui="{ content: 'dark:[--ui-primary:var(--color-brand-400)]' }">
							<UButton
								color="neutral"
								variant="outline"
								icon="i-lucide-calendar"
								size="lg"
								class="w-full justify-start font-normal"
								:label="formattedDate"
							/>

							<template #content>
								<div class="bg-default p-3">
									<UCalendar
										:model-value="selectedDate"
										:min-value="today(zone)"
										:locale="locale"
										:week-starts-on="1"
										:year-controls="false"
										:prevent-deselect="true"
										color="primary"
										class="min-w-72"
										@update:model-value="updateDate"
									/>
								</div>
							</template>
						</UPopover>
					</UFormField>

					<UFormField
						:label="t('groups.activities.management.duplicate.time') + ' · ' + displayTimeZoneLabel"
						:error="clock && invalidLocalTime ? t('groups.activities.create.validation.clock_change') : errors.starts_at"
						required
					>
						<UInput
							v-model="clock"
							type="time"
							size="lg"
							class="w-full"
							step="60"
							:aria-describedby="timeHintId"
						/>
					</UFormField>
					<p :id="timeHintId" aria-live="polite" class="text-sm text-muted sm:col-span-2" v-if="timeHint">{{ timeHint }}</p>
				</div>

				<div class="divide-y divide-default border-y border-default">
					<div class="flex items-start justify-between gap-5 py-4">
						<div class="min-w-0">
							<div class="flex flex-wrap items-center gap-2">
								<p class="font-medium text-toned">
									{{ t('groups.activities.management.duplicate.create_as_planned') }}
								</p>
								<UBadge
									color="neutral"
									variant="soft"
									:label="t(`groups.activities.statuses.${targetStatus}`)"
								/>
							</div>
							<p class="mt-1 text-sm text-muted">
								{{ t(`groups.activities.management.duplicate.${form.create_as_planned ? 'planned_help' : 'draft_help'}`) }}
							</p>
						</div>
						<USwitch v-model="form.create_as_planned" />
					</div>

					<div
						v-for="option in external ? [] : assignmentOptions"
						:key="option.key"
						class="py-4"
					>
						<USwitch
							v-model="form[option.key]"
							:label="t(`groups.activities.management.duplicate.${option.key}`)"
							:description="t('groups.activities.management.duplicate.assignment_count', { count: option.count })"
							:disabled="option.count === 0"
							:ui="{ root: 'w-full flex-row-reverse justify-between gap-5', wrapper: 'ms-0' }"
						/>
					</div>
				</div>

				<UAlert
					color="neutral"
					variant="subtle"
					icon="i-lucide-copy-check"
					:title="selectedAssignments ? t('groups.activities.management.duplicate.roster_summary', { count: selectedAssignments }) : t('groups.activities.management.duplicate.empty_roster')"
					:description="t(external ? 'external_runs.duplicate' : 'groups.activities.management.duplicate.reset_notice')"
				/>
			</form>
		</template>

		<template #footer>
			<div class="flex w-full justify-end gap-2">
				<UButton
					color="neutral"
					variant="outline"
					:label="t('general.cancel')"
					:disabled="pending"
					@click="emit('update:open', false)"
				/>
				<UButton
					color="primary"
					icon="i-lucide-copy-plus"
					:label="t('groups.activities.management.duplicate.action')"
					:loading="pending"
					:disabled="!canSubmit"
					@click="submit"
				/>
			</div>
		</template>
	</UModal>
</template>
