<script setup lang="ts">
import type { SubmittedApplicationData } from "../../../Types/ActivityApplications";
import SubmittedApplicationDetails from "@/components/Groups/Activities/SubmittedApplicationDetails.vue";
import { computed, defineAsyncComponent, ref } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import { useToast } from "@nuxt/ui/composables";
import SeoHead from "@/components/Shared/SeoHead.vue";
import AddToCalendarMenu from "@/components/Groups/Activities/AddToCalendarMenu.vue";
import { localizedValue } from "@/utils/localizedValue";
import { getActivityStatusMeta } from "@/utils/activityStatusMeta";
import { formatRelativeTime } from "@/utils/formatRelativeTime";
import { useMinuteTicker } from "@/composables/useMinuteTicker";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";

const { formatDateTime } = useDateTimeFormat();
const ApplicationEditSlideover = defineAsyncComponent(() => import("@/components/Groups/Activities/ApplicationEditSlideover.vue"));
const editing = ref(false);

function returnToApplication() {
    editing.value = false;
    router.reload({ only: ['application', 'applicationSchema', 'confirmation', 'activity'] });
}

const props = defineProps<SubmittedApplicationData & {
	group: {
		id: number
		name: string
		slug: string
		is_public: boolean
		features: {
			calendar_sync_enabled: boolean
		}
	}
	activity: {
		id: number
		activity_type: {
			id: number | null
			slug: string | null
			draft_name: Record<string, string | null | undefined> | null | undefined
		}
		title: string | null
		description: string | null
		notes: string | null
		status: string
		starts_at: string | null
		duration_hours: number | null
		target_prog_point_key: string | null
		target_prog_point_label: Record<string, string | null | undefined> | null
		organized_by: {
			id: number
			name: string
			avatar_url: string | null
		} | null
		organized_by_character: {
			id: number
			user_id: number
			name: string
			avatar_url: string | null
		} | null
	}
	secretKey?: string
	guestAccessToken?: string
}>();

const { t, locale } = useI18n();
const page = usePage();
const toast = useToast();
const fallbackLocale = computed(() => String(page.props.locale?.fallback ?? "en"));
const relativeTimeTick = useMinuteTicker();

const activityTypeName = computed(() => {
	return localizedValue(props.activity.activity_type?.draft_name, locale.value, fallbackLocale.value)
		|| props.activity.activity_type?.slug
		|| t("groups.activities.cards.unknown_type");
});

const activityTitle = computed(() => props.activity.title || activityTypeName.value);
const targetProgPointLabel = computed(() => (
	localizedValue(props.activity.target_prog_point_label, locale.value, fallbackLocale.value)
	|| props.activity.target_prog_point_key
	|| null
));
const activityRouteParameters = computed(() => ({
	group: props.group.slug,
	activity: props.activity.id,
	secretKey: props.secretKey || undefined,
}));
const overviewUrl = computed(() => route("groups.activities.overview", activityRouteParameters.value));
const calendarUrl = computed(() => route("groups.activities.calendar", activityRouteParameters.value));
const statusMeta = computed(() => getActivityStatusMeta(props.activity.status));
const seoDescription = computed(() => t("meta.seo.activities.application_status_description", {
	title: activityTitle.value,
	group: props.group.name,
}));

const dateLabel = computed(() => {
	if (!props.activity.starts_at) {
		return t("groups.activities.cards.no_time");
	}

	return formatDateTime(new Date(props.activity.starts_at), {
		year: "numeric",
		month: "2-digit",
		day: "2-digit",
	});
});

const startsAtLabel = computed(() => {
	if (!props.activity.starts_at) {
		return t("groups.activities.cards.no_time");
	}

	return formatDateTime(new Date(props.activity.starts_at), {
		hour: "2-digit",
		minute: "2-digit",
		timeZoneName: "short",
	});
});

const timeDurationLabel = computed(() => {
	if (!props.activity.starts_at) {
		return t("groups.activities.cards.no_time");
	}

	const relativeStartsAtLabel = formatRelativeTime(
		props.activity.starts_at,
		locale.value,
		t("notifications.ui.just_now"),
		t("groups.activities.cards.no_relative_time"),
		relativeTimeTick.value,
	);
	const duration = props.activity.duration_hours
		? ` - ${t("groups.activities.management.overview.duration", { count: props.activity.duration_hours })}`
		: "";

	return `${startsAtLabel.value} (${relativeStartsAtLabel})${duration}`;
});

const organizerLabel = computed(() => {
	return props.activity.organized_by_character?.name
		|| props.activity.organized_by?.name
		|| t("groups.activities.cards.no_organizer");
});

const displayGroupName = computed(() => props.group.name || "—");

const truncateInlineText = (value: string, maxLength = 96) => {
	if (value.length <= maxLength) {
		return value;
	}

	return `${value.slice(0, maxLength - 1).trimEnd()}…`;
};

const confirmationTitle = computed(() => t(
	props.confirmation.view === "status"
		? "groups.activities.application.confirmation.status_title"
		: props.confirmation.mode === "updated"
			? "groups.activities.application.confirmation.updated_title"
			: "groups.activities.application.confirmation.submitted_title",
));

const confirmationDescription = computed(() => t(
	props.confirmation.view === "status"
		? "groups.activities.application.confirmation.status_description"
		: props.confirmation.mode === "updated"
			? "groups.activities.application.confirmation.updated_description"
			: "groups.activities.application.confirmation.submitted_description",
	{
		group: truncateInlineText(displayGroupName.value),
		type: activityTypeName.value,
	},
));

const isGuestApplication = computed(() => Boolean(props.guestAccessToken));
const goBack = () => {
	router.get(route("groups.activities.overview", {
		group: props.group.slug,
		activity: props.activity.id,
		secretKey: props.secretKey || undefined,
	}));
};

const goToLogin = () => {
	router.get(route("login"));
};

const goToRegister = () => {
	router.get(route("register"));
};

const copyStatusLink = async () => {
	if (typeof window === "undefined") {
		return;
	}

	try {
		await navigator.clipboard.writeText(window.location.href);
		toast.add({
			title: t("groups.activities.application.confirmation.copy_link_success_title"),
			description: t("groups.activities.application.confirmation.copy_link_success_description"),
			color: "success",
		});
	} catch (error) {
		toast.add({
			title: t("groups.activities.application.confirmation.copy_link_error_title"),
			description: t("groups.activities.application.confirmation.copy_link_error_description"),
			color: "error",
		});
	}
};
</script>

<template>
	<div class="w-full">
		<SeoHead
			:title="activityTitle"
			:description="seoDescription"
			noindex
		/>

		<UButton
			:label="t('groups.activities.application.back')"
			icon="i-lucide-arrow-left"
			variant="ghost"
			color="neutral"
			@click="goBack"
		/>

		<div class="mt-2 flex flex-col gap-6">
			<UCard class="dark:bg-elevated/25">
				<template #header>
					<div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
						<div class="flex min-w-0 flex-1 flex-col gap-1">
							<p class="font-semibold text-muted text-md">{{ t('groups.activities.application.run_info_title') }}</p>
							<h1 class="break-words [overflow-wrap:anywhere] font-semibold text-2xl text-toned">{{ activityTitle }}</h1>
							<p class="break-words [overflow-wrap:anywhere] whitespace-pre-wrap text-sm text-muted">{{ activity.description || t('groups.activities.application.confirmation.run_info_subtitle') }}</p>
						</div>

						<div class="flex h-full flex-col items-start justify-center gap-4 xl:items-end">
							<div class="flex flrex-row gap-2">
								<UBadge
									size="md"
									variant="subtle"
									:color="statusMeta.color"
									:icon="statusMeta.icon"
									:label="t(`groups.activities.statuses.${activity.status}`)"
								/>
								<UBadge
									color="neutral"
									variant="soft"
									size="md"
									:label="activityTypeName"
								/>
							</div>
							<div class="flex flex-row gap-2 text-sm text-muted xl:items-end">
								<div class="inline-flex items-center gap-2">
									<UIcon name="i-lucide-calendar-days" class="size-4" />
									<span>{{ dateLabel }}</span>
								</div>

								<div class="inline-flex items-center gap-2">
									<UIcon name="i-lucide-clock-3" class="size-4" />
									<span>{{ timeDurationLabel }}</span>
								</div>
							</div>
						</div>
					</div>
				</template>

				<div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
					<div class="inline-flex items-center gap-2">
						<span class="text-muted">{{ t('groups.activities.management.overview.group') }}:</span>
						<span class="block max-w-128 truncate font-medium text-toned">{{ displayGroupName }}</span>
					</div>

					<div class="hidden h-4 w-px bg-default md:block"></div>

					<div class="inline-flex items-center gap-2">
						<span class="text-muted">{{ t('groups.activities.management.organizer') }}:</span>
						<UUser
							v-if="activity.organized_by_character"
							:name="activity.organized_by_character.name"
							:avatar="activity.organized_by_character.avatar_url ? { src: activity.organized_by_character.avatar_url, alt: activity.organized_by_character.name } : undefined"
							size="sm"
						/>
						<span v-else class="font-medium text-toned">{{ organizerLabel }}</span>
					</div>
				</div>
			</UCard>

			<UCard class="dark:bg-elevated/25">
				<div class="flex flex-col gap-5">
					<UAlert
						color="success"
						variant="soft"
						icon="i-lucide-circle-check-big"
						:title="confirmationTitle"
						:description="confirmationDescription"
					/>

					<div
						v-if="isGuestApplication"
						class="rounded-sm border border-warning/30 bg-warning/10 px-4 py-4"
					>
						<div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
							<div class="flex min-w-0 gap-3">
								<UIcon name="i-lucide-link-2" class="mt-0.5 size-5 shrink-0 text-warning" />
								<div class="space-y-1">
									<p class="font-medium text-toned">
										{{ t('groups.activities.application.confirmation.guest_link_title') }}
									</p>
									<p class="text-sm text-muted">
										{{ t('groups.activities.application.confirmation.guest_link_description') }}
									</p>
								</div>
							</div>

							<div class="flex flex-wrap items-center gap-2">
								<UButton
									color="neutral"
									variant="soft"
									size="sm"
									icon="i-lucide-copy"
									:label="t('groups.activities.application.confirmation.copy_link')"
									@click="copyStatusLink"
								/>
							</div>
						</div>
					</div>

					<div
						v-if="isGuestApplication"
						class="rounded-sm border border-info/30 bg-info/10 px-4 py-4"
					>
						<div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
							<div class="flex min-w-0 gap-3">
								<UIcon name="i-lucide-info" class="mt-0.5 size-5 shrink-0 text-info" />
								<div class="space-y-1">
									<p class="font-medium text-toned">
										{{ t('groups.activities.application.confirmation.guest_cta_title') }}
									</p>
									<p class="text-sm text-muted">
										{{ t('groups.activities.application.confirmation.guest_cta_description') }}
									</p>
								</div>
							</div>

							<div class="flex flex-wrap items-center gap-2">
								<UButton
									color="neutral"
									variant="outline"
									size="sm"
									:label="t('auth.login')"
									@click="goToLogin"
								/>
								<UButton
									color="neutral"
									variant="outline"
									size="sm"
									:label="t('auth.register')"
									@click="goToRegister"
								/>
							</div>
						</div>
					</div>

					<SubmittedApplicationDetails
						:group-slug="group.slug" :activity-id="activity.id" :secret-key="secretKey"
						:guest-access-token="guestAccessToken" :application="application"
						:application-schema="applicationSchema" :confirmation="confirmation"
						@edit="editing = true"
					>
						<template #actions>
							<UButton
								type="button"
								color="neutral"
								variant="outline"
								size="lg"
								:label="t('groups.activities.application.confirmation.back_to_overview')"
								@click="goBack"
							/>
							<AddToCalendarMenu
								v-if="confirmation.view === 'confirmation' && confirmation.mode === 'submitted'"
								:title="activityTitle"
								:group-name="group.name"
								:starts-at="activity.starts_at"
								:duration-hours="activity.duration_hours"
								:status="activity.status"
								:overview-url="overviewUrl"
								:ics-url="calendarUrl"
								:enabled="group.features.calendar_sync_enabled"
								:notes="activity.notes"
								:progress-point="targetProgPointLabel"
								size="lg"
							/>
						</template>
					</SubmittedApplicationDetails>
                <ApplicationEditSlideover v-if="editing" :group-slug="group.slug" :activity-id="activity.id"
                    :application-id="application.id" :secret-key="secretKey" :guest-access-token="guestAccessToken"
                    @closed="returnToApplication" />
				</div>
			</UCard>
		</div>
	</div>
</template>
