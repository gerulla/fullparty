<script setup lang="ts">
import { computed, ref } from "vue";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import { useToast } from "@nuxt/ui/composables";
import type { SubmittedApplicationData } from "../../../Types/ActivityApplications";
import SubmittedApplicationAnswers from "./SubmittedApplicationAnswers.vue";
import PlayerPlatformIcons from "@/components/Shared/PlayerPlatformIcons.vue";
import { getRunParticipationMeta } from "@/utils/runParticipationMeta";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";

const props = defineProps<SubmittedApplicationData & {
    groupSlug: string
    activityId: number
    secretKey?: string | null
    guestAccessToken?: string | null
}>();
const emit = defineEmits<{ edit: [] }>();

const { t } = useI18n();
const { formatDateTime, timeDisplayLabel } = useDateTimeFormat();
const toast = useToast();
const withdrawalModalOpen = ref(false);
const isWithdrawing = ref(false);

const character = computed(() => props.application.applicant_character);
const location = computed(() => [character.value?.world, character.value?.datacenter].filter(Boolean).join(' · '));
const submittedAtLabel = computed(() => props.application.submitted_at
    ? formatDateTime(props.application.submitted_at, { dateStyle: 'medium', timeStyle: 'short' }) + ' ' + timeDisplayLabel.value
    : null);

const applicationStatusMeta = computed(() => getRunParticipationMeta(props.participationStatus ?? props.application.status));
const statusLabel = computed(() => props.participationStatus
    ? t(`runs.participation.statuses.${props.participationStatus}`)
    : t(`groups.activities.application.confirmation.statuses.${props.application.status}`));

const withdrawalActionLabel = computed(() => (
	props.application?.is_rostered
		? t("applications.withdraw.action_run")
		: t("applications.withdraw.action_application")
));
const withdrawalConfirmDescription = computed(() => (
	props.application?.is_rostered
		? t("applications.withdraw.confirm_description_run")
		: t("applications.withdraw.confirm_description_application")
));

const openWithdrawalModal = () => {
	withdrawalModalOpen.value = true;
};

const closeWithdrawalModal = () => {
	if (isWithdrawing.value) {
		return;
	}

	withdrawalModalOpen.value = false;
};

const withdrawApplication = () => {
	if (!props.application || isWithdrawing.value) {
		return;
	}

	isWithdrawing.value = true;

	if (props.guestAccessToken) {
		router.delete(route("groups.activities.application.destroy-guest", {
			group: props.groupSlug,
			activity: props.activityId,
			accessToken: props.guestAccessToken,
			secretKey: props.secretKey || undefined,
		}), {
			onFinish: () => {
				isWithdrawing.value = false;
				withdrawalModalOpen.value = false;
			},
		});

		return;
	}

	router.delete(route("account.applications.destroy", {
		application: props.application.id,
	}), {
		onSuccess: () => {
			toast.add({
				title: t("applications.withdraw.success_title"),
				description: t("applications.withdraw.success_description"),
				color: "success",
			});
		},
		onError: () => {
			toast.add({
				title: t("applications.withdraw.error_title"),
				description: t("applications.withdraw.error_description"),
				color: "error",
			});
		},
		onFinish: () => {
			isWithdrawing.value = false;
			withdrawalModalOpen.value = false;
		},
	});
};
</script>

<template>
	<div class="@container flex flex-col gap-5">
        <header class="grid min-w-0 gap-4 rounded-2xl bg-elevation-1 p-4 shadow-md ring-1 ring-elevation-3 @lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)] @lg:items-center @lg:px-5 dark:bg-elevation-4 dark:ring-elevation-6">
            <UUser :name="character?.name || t('applications.unknown_character')"
                :avatar="{ src: character?.avatar_url || undefined, icon: 'i-lucide-user-round' }"
                class="min-w-0 gap-4" :ui="{ avatar: 'size-14 shrink-0 rounded-xl @lg:size-18', wrapper: 'min-w-0', name: 'text-lg leading-snug font-bold whitespace-normal wrap-anywhere', description: 'mt-1 flex flex-col items-start gap-1.5 text-sm text-toned' }">
                <template v-if="location || application.platforms?.length" #description>
                    <span v-if="location">{{ location }}</span>
                    <PlayerPlatformIcons :platforms="application.platforms" />
                </template>
            </UUser>
            <div class="flex min-w-0 flex-col items-start gap-2 border-t border-default pt-3 @lg:border-t-0 @lg:border-s @lg:ps-5 @lg:pt-0">
                <UBadge :color="applicationStatusMeta?.color ?? 'neutral'" :icon="applicationStatusMeta?.icon"
                    :label="statusLabel" variant="soft" size="lg" class="rounded-lg" />
                <div v-if="submittedAtLabel" class="flex items-start gap-2 text-sm text-toned">
                    <UIcon name="i-lucide-calendar-days" class="mt-0.5 size-4 shrink-0 text-muted" />
                    <time :datetime="application.submitted_at ?? undefined">{{ t('groups.activities.application.confirmation.submitted_at', { date: submittedAtLabel }) }}</time>
                </div>
            </div>
        </header>

        <section v-if="application.review_reason" class="space-y-1.5 rounded-xl bg-elevated/50 p-4">
            <h3 class="text-sm font-medium text-default">{{ t('groups.activities.application.confirmation.review_reason_title') }}</h3>
            <p class="text-base whitespace-pre-line text-toned wrap-anywhere">{{ application.review_reason }}</p>
        </section>

        <SubmittedApplicationAnswers v-if="applicationSchema.length" :questions="applicationSchema" :answers="application.answers" />

        <section v-if="application.squad" class="space-y-1.5">
            <h3 class="text-sm font-medium text-default">{{ t('groups.activities.management.queue.modal.inspector.squad') }}</h3>
            <p class="text-base text-highlighted wrap-anywhere">{{ application.squad }}</p>
        </section>

        <section class="space-y-2 border-t border-default pt-4">
            <h3 class="text-sm font-medium text-default">{{ t('groups.activities.management.queue.modal.inspector.application_note') }}</h3>
            <p class="text-base leading-relaxed whitespace-pre-line wrap-anywhere" :class="application.notes ? 'text-toned' : 'text-muted'">
                {{ application.notes || t('groups.activities.application.confirmation.no_notes') }}
            </p>
        </section>

        <UAlert v-if="!confirmation.can_edit" color="warning" variant="soft" icon="i-lucide-lock-keyhole"
            class="rounded-xl" :title="t('groups.activities.application.form.locked_title')"
            :description="t('groups.activities.application.form.locked_description')" />

		<div v-if="$slots.actions || confirmation.show_edit || confirmation.can_withdraw" class="flex flex-wrap items-center gap-3 border-t border-default pt-2">
			<slot name="actions" />
			<UButton
				v-if="confirmation.show_edit"
				:disabled="!confirmation.can_edit"
				type="button"
				color="neutral"
				size="lg"
				icon="i-lucide-pencil-line"
				:label="t('groups.activities.application.confirmation.edit_application')"
				@click="emit('edit')"
			/>
			<UButton
				v-if="confirmation.can_withdraw"
				type="button"
				color="error"
				variant="soft"
				size="lg"
				icon="i-lucide-trash-2"
				:label="withdrawalActionLabel"
				@click="openWithdrawalModal"
			/>
		</div>
	</div>
	<UModal
		:open="withdrawalModalOpen"
		:title="t('applications.withdraw.confirm_title')"
		:description="withdrawalConfirmDescription"
		@update:open="(open) => { if (!open) closeWithdrawalModal(); }"
	>
		<template #body>
			<div class="space-y-4">
				<UAlert
					color="warning"
					variant="soft"
					icon="i-lucide-triangle-alert"
					:title="t('applications.withdraw.warning_title')"
					:description="t('applications.withdraw.warning_description')"
				/>
			</div>
		</template>

		<template #footer>
			<div class="flex w-full items-center justify-end gap-2">
				<UButton
					color="neutral"
					variant="outline"
					:label="t('general.cancel')"
					:disabled="isWithdrawing"
					@click="closeWithdrawalModal"
				/>
				<UButton
					color="error"
					variant="soft"
					icon="i-lucide-trash-2"
					:label="withdrawalActionLabel"
					:loading="isWithdrawing"
					@click="withdrawApplication"
				/>
			</div>
		</template>
	</UModal>
</template>
