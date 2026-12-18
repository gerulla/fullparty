<script setup lang="ts">
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import { usePage } from "@inertiajs/vue3";
import { localizedValue } from "@/utils/localizedValue";
import { setQueueApplicationDragData } from "@/components/Groups/Activities/rosterDragData";
import MemberNotesButton from "@/components/Shared/Notes/MemberNotesButton.vue";
import type { LocalizedText } from "@/Types/Common";
import type { QueueApplication } from "@/Types/ActivityQueue";
import { createDateTimeFormatter } from "@/utils/dateTimeFormat";
import { translatePhantomJobName, translateRaidPositionName } from "@/utils/characterJobTranslations";

const props = defineProps<{
	application: QueueApplication
	inEditor?: boolean
	readOnly?: boolean
}>();
const emit = defineEmits<{
	openDetails: [application: QueueApplication]
	openNotes: [userId: number]
}>();

const { t, locale } = useI18n();
const page = usePage();
const fallbackLocale = computed(() => String(page.props.locale?.fallback ?? 'en'));

const localizedText = (value: LocalizedText, fallback: string) => (
	localizedValue(value, locale.value, fallbackLocale.value) || fallback
);

const answerBadgeColor = (source: string | null, value: string) => {
	const normalized = value.trim().toLowerCase();

	if (normalized === 'yes') {
		return 'success';
	}

	if (normalized === 'no') {
		return 'error';
	}

	if (source === 'phantom_jobs') {
		return 'secondary';
	}

	if (source === 'raid_positions' || source === 'static_options') {
		return 'warning';
	}

	return 'neutral';
};

const answerValueLabel = (source: string | null, questionKey: string, value: string): string => {
    if (value === 'Yes') return t('general.yes');
    if (value === 'No') return t('general.no');
	if (source === 'phantom_jobs') {
		return translatePhantomJobName(t, { name: value }, value);
	}

	if (source === 'raid_positions' || questionKey.toLowerCase().includes('position')) {
		return translateRaidPositionName(t, { name: value }, value);
	}

	return value;
};

const applicantCharacter = computed(() => (
	props.application.is_guest
		? props.application.applicant_character
		: props.application.selected_character
		? {
			name: props.application.selected_character.name,
			avatar_url: props.application.selected_character.avatar_url,
			world: props.application.selected_character.world,
			datacenter: props.application.selected_character.datacenter,
		}
		: props.application.applicant_character
));

const displayName = computed(() => (
	applicantCharacter.value?.name
	|| props.application.user?.name
	|| t('groups.activities.management.queue.unknown_applicant')
));

const avatarUrl = computed(() => (
	(props.inEditor && props.application.user?.avatar_url)
	|| applicantCharacter.value?.avatar_url
	|| props.application.user?.avatar_url
	|| undefined
));

const description = computed(() => {
	if (props.inEditor) {
		const account = props.application.user?.name;
		return [account !== displayName.value ? account : null, applicantCharacter.value?.world].filter(Boolean).join(' · ');
	}
	const parts = [
		props.application.is_guest ? t('groups.activities.management.queue.guest_badge') : props.application.user?.name || null,
		applicantCharacter.value?.world || null,
	];

	return parts.filter(Boolean).join(' • ');
});

const submittedAtLabel = computed(() => {
	if (!props.application.submitted_at) {
		return t('groups.activities.management.queue.no_submission_time');
	}

	return createDateTimeFormatter(locale.value, {
		year: 'numeric',
		month: '2-digit',
		day: '2-digit',
		hour: '2-digit',
		minute: '2-digit',
	}).format(new Date(props.application.submitted_at));
});

const editedAtLabel = computed(() => {
	if (!props.application.edited_at) {
		return null;
	}

	return createDateTimeFormatter(locale.value, {
		year: 'numeric',
		month: '2-digit',
		day: '2-digit',
		hour: '2-digit',
		minute: '2-digit',
	}).format(new Date(props.application.edited_at));
});

const summaryAnswers = computed(() => props.application.answers
	.filter((answer) => {
		if (answer.display_values.length === 0) {
			return false;
		}

		if (answer.source === 'phantom_jobs') {
			return true;
		}

		if (answer.source === 'raid_positions' || answer.source === 'static_options') {
			return answer.question_key.toLowerCase().includes('position');
		}

		return false;
	})
	.slice(0, 3)
	.map((answer) => ({
		key: answer.question_key,
		label: localizedText(answer.question_label, answer.question_key),
		source: answer.source,
		displayValues: answer.display_values
			.slice(0, 4)
			.map((value) => answerValueLabel(answer.source, answer.question_key, value)),
		remainingCount: Math.max(0, answer.display_values.length - 4),
	})));

const classAnswer = computed(() => props.application.answers.find((answer) => answer.source === 'character_classes') ?? null);
const playableRoles = computed(() => classAnswer.value?.role_values ?? []);
const roleLabelKey = (role: string): string | null => {
	if (role === 'Tank') {
		return 'groups.activities.application.class_picker.categories.tank';
	}

	if (role === 'Healer') {
		return 'groups.activities.application.class_picker.categories.healer';
	}

	if (role === 'Melee') {
		return 'groups.activities.application.class_picker.categories.melee';
	}

	if (role === 'Phys Ranged') {
		return 'groups.activities.application.class_picker.categories.phys';
	}

	if (role === 'Magic Ranged') {
		return 'groups.activities.application.class_picker.categories.magic';
	}

	return null;
};
const roleLabel = (role: string) => {
	const key = roleLabelKey(role);
	return key ? t(key) : role;
};

const notePreview = computed(() => {
	if (!props.application.notes) {
		return null;
	}

	return props.application.notes.length > 120
		? `${props.application.notes.slice(0, 120)}...`
		: props.application.notes;
});

const canDragToRoster = computed(() => !props.readOnly && Boolean(props.application.selected_character));
const handleDragStart = (event: DragEvent) => {
	if (!canDragToRoster.value) {
		event.preventDefault();
		return;
	}

	setQueueApplicationDragData(event, props.application);

	if (event.dataTransfer) {
		event.dataTransfer.effectAllowed = 'copyMove';
	}
};
</script>

<template>
	<div
		:class="[inEditor
			? 'queue-card rounded-xl border border-default/65 bg-elevation-1 p-3.5 shadow-sm transition-shadow hover:border-primary/45 hover:shadow-md focus-within:ring-2 focus-within:ring-primary dark:bg-elevation-3'
			: 'border border-default bg-default px-4 py-4 transition-all hover:border-brand hover:scale-105',
			canDragToRoster ? 'cursor-grab active:cursor-grabbing' : 'cursor-default']"
		:data-queue-applicant="inEditor && canDragToRoster ? application.id : undefined"
		:draggable="canDragToRoster"
		@dragstart="handleDragStart"
	>
		<!-- Queue card header: applicant identity and original application number -->
		<div class="flex items-start justify-between gap-3">
			<div v-if="inEditor" class="flex min-w-0 items-center gap-2.5">
				<span data-queue-avatar class="pointer-events-none inline-flex size-10 shrink-0 rounded-full ring-1 ring-default/70">
					<UAvatar :src="avatarUrl" :alt="displayName" class="size-full rounded-full bg-elevation-3 text-toned dark:bg-elevation-4" />
				</span>
				<div class="min-w-0">
					<p class="text-sm leading-5 font-semibold wrap-anywhere text-highlighted">{{ displayName }}</p>
					<p v-if="description" class="mt-0.5 text-xs leading-4 wrap-anywhere text-muted">{{ description }}</p>
				</div>
			</div>
			<UUser v-else
				:name="displayName"
				:description="description || undefined"
				:avatar="avatarUrl ? { src: avatarUrl, loading: 'lazy' } : undefined"
				size="lg"
			/>

			<div class="flex shrink-0 flex-wrap items-center justify-end gap-1">
				<UBadge
					v-if="props.application.is_guest"
					color="warning"
					variant="soft"
					:label="t('groups.activities.management.queue.guest_badge')"
				/>
				<UBadge
					v-if="application.application_number"
					color="neutral"
					variant="subtle"
					:label="`#${application.application_number}`"
					:title="t('groups.activities.management.queue.application_number', { number: application.application_number })"
					:aria-label="t('groups.activities.management.queue.application_number', { number: application.application_number })"
				/>
				<UIcon v-if="inEditor && canDragToRoster" name="i-lucide-grip-vertical" aria-hidden="true" class="size-4 text-dimmed" />
			</div>
		</div>

		<p class="mt-3 flex flex-wrap items-center gap-1.5 text-xs text-muted">
			<UIcon v-if="inEditor" name="i-lucide-calendar-days" aria-hidden="true" class="size-3.5" />
			<span>{{ submittedAtLabel }}</span>
			<span v-if="editedAtLabel" class="inline-flex items-center gap-1">
				<span aria-hidden="true">•</span>
				<UIcon name="i-lucide-edit" class="size-3.5" />
				<span>{{ editedAtLabel }}</span>
			</span>
		</p>

		<!-- Preview-only role summary for fast queue scanning -->
		<div v-if="playableRoles.length > 0" class="mt-4 space-y-2">
			<p :class="inEditor ? 'text-xs font-medium text-toned' : 'text-[11px] font-medium uppercase tracking-[0.12em] text-muted'">
				{{ t('groups.activities.management.queue.can_play') }}
			</p>

			<div class="flex flex-wrap gap-2">
				<UBadge
					v-for="role in playableRoles"
					:key="role"
					:color="role === 'Tank'
						? 'info'
						: role === 'Healer'
							? 'success'
							: role === 'Melee'
								? 'error'
								: role === 'Phys Ranged'
									? 'warning'
									: role === 'Magic Ranged'
										? 'secondary'
										: 'neutral'"
					variant="soft"
					:label="roleLabel(role)"
				/>
			</div>
		</div>

		<!-- Preview-only roster-relevant answers such as phantom jobs and positions -->
		<div v-if="summaryAnswers.length > 0" class="mt-4 space-y-3">
			<div
				v-for="answer in summaryAnswers"
				:key="answer.key"
				class="space-y-2"
			>
				<p :class="inEditor ? 'text-xs font-medium text-toned' : 'text-[11px] font-medium uppercase tracking-[0.12em] text-muted'">
					{{ answer.label }}
				</p>

				<div class="flex flex-wrap gap-2">
					<UBadge
						v-for="value in answer.displayValues"
						:key="`${answer.key}-${value}`"
						:color="answerBadgeColor(answer.source, value)"
						variant="soft"
						:label="value"
					/>
					<UBadge
						v-if="answer.remainingCount > 0"
						color="neutral"
						variant="soft"
						:label="`+${answer.remainingCount}`"
					/>
				</div>
			</div>
		</div>

		<p v-if="notePreview" class="mt-4 text-sm text-toned" :class="{ 'rounded-lg bg-elevation-2 px-3 py-2 leading-relaxed wrap-anywhere dark:bg-elevation-2/75': inEditor }">
			{{ notePreview }}
		</p>

		<!-- Queue card action: opens the full application detail modal -->
		<div class="mt-4 grid grid-cols-2 items-center gap-2" :class="{ 'border-t border-default/60 pt-3': inEditor }">
			<UButton
				color="neutral"
				:variant="inEditor ? 'soft' : 'outline'"
				size="md"
				:icon="inEditor ? 'i-lucide-file-user' : 'i-lucide-expand'"
				class="flex-1 items-center justify-center"
				:class="{ 'col-span-2': !props.application.user?.note_summary.can_view }"
				:label="t('general.view')"
				@click="emit('openDetails', props.application)"
			/>
			<MemberNotesButton
				v-if="props.application.user"
				:user-id="props.application.user.id"
				:note-summary="props.application.user.note_summary"
				show-severity-indicator
				color="secondary"
				variant="soft"
				size="md"
				class="flex-1 items-center justify-center"
				@open="emit('openNotes', $event)"
			/>
		</div>
	</div>
</template>

<style scoped>
.queue-card :deep(button) {
	border-radius: var(--radius-lg);
}
.queue-card :deep(span[data-slot="base"]) {
	border-radius: var(--radius-md);
}
</style>
