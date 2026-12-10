<script setup lang="ts">
import type { ActivityApplicationCharacterOption, ActivityApplicationRecord, ApplicationQuestion, GuestCharacterSearchResult, GuestWorldOption, RememberedApplicationDefaults, RunApplicationSubmission } from "@/Types/ActivityApplications";
import { computed, ref } from "vue";
import axios from "axios";
import { router, useForm } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import { useToast } from "@nuxt/ui/composables";
import GuestCharacterSearch from "./GuestCharacterSearch.vue";
import ApplicationSquadPicker from "./ApplicationSquadPicker.vue";
import CharacterPickerRow from "@/components/Characters/CharacterPickerRow.vue";
import ApplicationQuestionField from "@/components/Groups/Activities/ApplicationQuestionField.vue";
import { activityTextLimits } from "@/utils/activityTextLimits";
import { orderApplicationQuestions } from "@/utils/applicationQuestionLayout";

const props = defineProps<{
	groupSlug: string
	activityId: number
	secretKey?: string
	guestAccessToken?: string
	characters: ActivityApplicationCharacterOption[]
	questions: ApplicationQuestion[]
	squadOptions: string[] | null
	application: ActivityApplicationRecord | null
	rememberedApplicationDefaults: RememberedApplicationDefaults | null
	acceptsApplications: boolean
	canApply: boolean
	canApplyAsGuest: boolean
	canEditApplication: boolean
	canWithdrawApplication?: boolean
	requiresLogin: boolean
	guestWorlds: GuestWorldOption[]
	embedded?: boolean
}>();

const emit = defineEmits<{
	withdraw: []
	saving: [value: boolean]
	editFinished: [saved: boolean]
	submitted: [result: RunApplicationSubmission]
}>();

const { t } = useI18n();
const toast = useToast();

const showRememberChoicesOption = computed(() => props.application === null && props.canApply);
const rememberedDefaults = computed(() => showRememberChoicesOption.value
	? props.rememberedApplicationDefaults
	: null);

const form = useForm({
	selected_character_id: props.application?.selected_character_id
		?? rememberedDefaults.value?.selected_character_id
		?? props.characters[0]?.id
		?? null,
	notes: props.application?.notes ?? rememberedDefaults.value?.notes ?? '',
	squad: props.application?.squad ?? null,
	answers: Object.fromEntries(props.questions.map((question) => [
		question.key,
		props.application?.answers?.[question.key]
			?? rememberedDefaults.value?.answers?.[question.key]
			?? (question.type === 'multi_select' || question.type === 'holster_pair_list' ? [] : question.type === 'boolean' ? false : ''),
	])),
	remember_application_defaults: showRememberChoicesOption.value,
});

const selectedCharacter = computed(() => props.characters.find((character) => character.id === form.selected_character_id) || null);
const orderedQuestions = computed(() => orderApplicationQuestions(props.questions));

const favoriteOptionKeysForQuestion = (question: ApplicationQuestion): string[] => {
	if (!selectedCharacter.value) {
		return [];
	}

	if (question.source === "character_classes") {
		return selectedCharacter.value.preferred_character_class_ids;
	}

	if (question.source === "phantom_jobs") {
		return selectedCharacter.value.preferred_phantom_job_ids;
	}

	return [];
};
const applicationsClosed = computed(() => !props.acceptsApplications);
const guestModeEnabled = computed(() => props.acceptsApplications && !props.canApply && props.canApplyAsGuest);
const applicationLocked = computed(() => props.acceptsApplications && props.application !== null && !props.canEditApplication);
const showLoginRequiredAlert = computed(() => props.requiresLogin);
const showNoCharactersAlert = computed(() => props.acceptsApplications && props.canApply && props.characters.length === 0);
const selectedGuestCharacter = ref<GuestCharacterSearchResult | null>(props.application?.applicant_character
	? {
		lodestone_id: props.application.applicant_character.lodestone_id,
		name: props.application.applicant_character.name,
		world: props.application.applicant_character.world,
		datacenter: props.application.applicant_character.datacenter,
		avatar_url: props.application.applicant_character.avatar_url,
		profile_url: null,
	}
	: null);
const canSubmit = computed(() => {
	if (form.processing) {
		return false;
	}

	if (applicationLocked.value) {
		return false;
	}

	if (applicationsClosed.value) {
		return false;
	}

	if (props.canApply) {
		return props.characters.length > 0;
	}

	if (props.canApplyAsGuest) {
		return selectedGuestCharacter.value !== null;
	}

	return false;
});

const goToLogin = () => {
	router.get(route('login'));
};

const goToCharacters = () => {
	router.get(route('account.characters'));
};

const submit = async () => {
	if (!canSubmit.value) {
		return;
	}

	const targetRoute = props.application
		? props.guestAccessToken
			? 'groups.activities.application.update-guest'
			: 'groups.activities.application.update'
		: 'groups.activities.application.store';

	const routeParams: Record<string, string | number | undefined> = {
		group: props.groupSlug,
		activity: props.activityId,
		secretKey: props.secretKey || undefined,
	};

	if (props.guestAccessToken) {
		routeParams.accessToken = props.guestAccessToken;
	}

	const data = form.data();
	const payload = {
		...data,
		squad: props.squadOptions == null ? undefined : data.squad,
		selected_character_id: props.canApply ? data.selected_character_id : null,
		remember_application_defaults: showRememberChoicesOption.value
			? Boolean(data.remember_application_defaults)
			: undefined,
		guest_applicant: props.canApplyAsGuest && selectedGuestCharacter.value
			? {
				lodestone_id: selectedGuestCharacter.value.lodestone_id,
				name: selectedGuestCharacter.value.name,
				world: selectedGuestCharacter.value.world,
				datacenter: selectedGuestCharacter.value.datacenter,
				avatar_url: selectedGuestCharacter.value.avatar_url,
			}
			: undefined,
	};

	const url = route(targetRoute, routeParams);
	if (props.embedded) {
		form.processing = true;
		form.clearErrors();
		emit('saving', true);
		try {
			const config = { headers: { Accept: 'application/json' } };
			if (props.application) {
				const response = await axios.put(url, { ...payload, application_id: props.application.id }, config);
				emit('editFinished', response.data?.updated === true);
			} else {
				const response = await axios.post<RunApplicationSubmission>(url, payload, config);
				emit('submitted', response.data);
			}
		} catch (error) {
			const title = t(props.application ? 'groups.activities.application.form.update_failed' : 'groups.activities.application.form.submit_failed');
			if (axios.isAxiosError(error) && error.response?.status === 422) {
				const { errors, message } = error.response.data;
				const fieldErrors = Object.fromEntries(Object.entries(errors ?? {}).map(([key, messages]) =>
					[key, Array.isArray(messages) ? messages[0] : messages]));
				form.setError(fieldErrors);
				toast.add({ color: 'error', title, description: Object.values(fieldErrors)[0] || message });
			} else if (props.application) {
				emit('editFinished', false);
			} else {
				toast.add({ color: 'error', title, description: axios.isAxiosError(error) ? error.response?.data?.message : undefined });
			}
		} finally {
			form.processing = false;
			emit('saving', false);
		}
		return;
	}

	form.transform(() => payload);
	if (props.application) {
		form.put(url);
	} else {
		form.post(url, { preserveState: 'errors' });
	}
};
</script>

<template>
	<UCard :class="embedded ? 'rounded-none bg-transparent ring-0' : 'dark:bg-elevated/25'"
		:ui="embedded ? { body: 'p-0 sm:p-0' } : undefined">
		<template v-if="!embedded" #header>
			<div class="flex flex-col gap-1">
				<p class="font-semibold text-md">{{ t('groups.activities.application.form.title') }}</p>
				<p class="text-sm text-muted">{{ t('groups.activities.application.form.subtitle') }}</p>
			</div>
		</template>

		<form class="@container flex min-w-0 flex-col gap-8" @submit.prevent="submit">
			<UAlert
				v-if="applicationsClosed"
				color="neutral"
				variant="soft"
				icon="i-lucide-clock-alert"
				:title="t('groups.activities.application.form.closed_title')"
				:description="t('groups.activities.application.form.closed_description')"
			/>

			<UAlert
				v-if="showLoginRequiredAlert"
				color="warning"
				variant="soft"
				icon="i-lucide-log-in"
				:title="t('groups.activities.application.form.login_required_title')"
				:description="t('groups.activities.application.form.login_required_description')"
			>
				<template #actions>
					<UButton
						color="warning"
						variant="outline"
						size="sm"
						icon="i-lucide-log-in"
						:label="t('auth.login')"
						@click.prevent="goToLogin"
					/>
				</template>
			</UAlert>

			<UAlert
				v-if="showNoCharactersAlert"
				color="warning"
				variant="soft"
				icon="i-lucide-user-round-x"
				:title="t('groups.activities.application.form.no_characters_title')"
				:description="t('groups.activities.application.form.no_characters_description')"
			>
				<template #actions>
					<UButton
						color="warning"
						variant="outline"
						size="sm"
						icon="i-lucide-user-round-plus"
						:label="t('navigation.sidebar.characters')"
						@click.prevent="goToCharacters"
					/>
				</template>
			</UAlert>

			<UAlert
				v-if="applicationLocked"
				color="warning"
				variant="soft"
				icon="i-lucide-lock"
				:title="t('groups.activities.application.form.locked_title')"
				:description="t('groups.activities.application.form.locked_description')"
			>
				<template #actions>
					<UButton
						v-if="canWithdrawApplication"
						color="error"
						variant="soft"
						size="sm"
						icon="i-lucide-trash-2"
						:label="application?.is_rostered ? t('applications.withdraw.action_run') : t('applications.withdraw.action_application')"
						@click.prevent="emit('withdraw')"
					/>
				</template>
			</UAlert>

			<UAlert
				v-if="guestModeEnabled"
				color="info"
				variant="soft"
				icon="i-lucide-info"
				:title="t('groups.activities.application.form.guest_mode_title')"
				:description="t('groups.activities.application.form.guest_mode_description')"
			>
				<template #actions>
					<UButton
						color="info"
						variant="outline"
						size="sm"
						icon="i-lucide-log-in"
						:label="t('auth.login')"
						@click.prevent="goToLogin"
					/>
				</template>
			</UAlert>

			<section v-if="canApply" class="space-y-5">
				<UFormField
					name="selected_character_id"
					:error="form.errors.selected_character_id"
				>
					<USelectMenu
						v-model="form.selected_character_id"
						:aria-label="t('groups.activities.application.form.character_field')"
						size="lg"
						variant="none"
						class="w-full rounded-lg bg-elevation-1 py-3 ps-4 pe-10 shadow-md hover:bg-elevation-2 focus-visible:ring-2 focus-visible:ring-primary dark:bg-elevation-3 dark:hover:bg-elevation-4"
						:class="{ 'ring-1 ring-error': form.errors.selected_character_id }"
						:items="characters"
						value-key="id"
						label-key="name"
						:filter-fields="['name', 'world', 'datacenter']"
						trailing-icon="i-lucide-chevron-down"
						:ui="{
							content: 'rounded-xl bg-elevation-1 shadow-lg dark:bg-elevation-3',
							item: 'items-center rounded-lg p-3 data-highlighted:not-data-disabled:before:bg-elevation-3 dark:data-highlighted:not-data-disabled:before:bg-elevation-5',
							trailingIcon: 'transition-transform group-data-[state=open]:rotate-180 motion-reduce:transition-none',
						}"
						:disabled="applicationLocked || !canApply || characters.length === 0"
						:placeholder="t('groups.activities.application.form.character_placeholder')"
					>
						<template v-if="selectedCharacter" #default>
							<CharacterPickerRow :character="selectedCharacter" selected />
						</template>
						<template #item-label="{ item }">
							<CharacterPickerRow :character="item" />
						</template>
					</USelectMenu>
				</UFormField>
			</section>

			<GuestCharacterSearch v-else-if="canApplyAsGuest" v-model="selectedGuestCharacter"
				:group-slug="groupSlug" :activity-id="activityId" :secret-key="secretKey" :worlds="guestWorlds" :disabled="applicationLocked" />

			<USeparator />
			<template v-if="orderedQuestions.length">
				<section class="flex min-w-0 flex-col gap-6">
					<ApplicationQuestionField
						v-for="question in orderedQuestions"
						:key="question.key"
						v-model="form.answers[question.key]"
						:question="question"
						:error="form.errors[`answers.${question.key}`] || form.errors[question.key]"
						:disabled="applicationLocked || !canSubmit"
						:favorite-option-keys="favoriteOptionKeysForQuestion(question)"
					/>
				</section>
				<USeparator />
			</template>

			<section class="space-y-5">
				<ApplicationSquadPicker
					v-if="squadOptions != null"
					v-model="form.squad"
					:options="squadOptions"
					:disabled="applicationLocked || !canSubmit"
					:error="form.errors.squad"
				/>
				<UFormField
					:label="t('groups.activities.application.form.notes_field')"
					:description="t('groups.activities.application.form.notes_description')"
					:error="form.errors.notes"
				>
					<UTextarea
						v-model="form.notes"
						size="lg"
						class="w-full"
						:rows="5"
						:maxlength="activityTextLimits.applicationNotes"
						:disabled="applicationLocked || !canSubmit"
						:placeholder="t('groups.activities.application.form.notes_placeholder')"
					/>
				</UFormField>
			</section>

			<template v-if="showRememberChoicesOption">
				<USeparator />
				<UCheckbox
					v-model="form.remember_application_defaults"
					:label="t('groups.activities.application.form.remember_defaults_label')"
					:description="t('groups.activities.application.form.remember_defaults_description')"
				/>
			</template>

			<div class="flex flex-wrap items-center gap-3">
				<UButton
					v-if="!applicationLocked"
					type="submit"
					color="neutral"
					size="lg"
					:icon="application ? 'i-lucide-save' : 'i-lucide-send'"
					:label="application
						? t('groups.activities.application.form.update')
						: t('groups.activities.application.form.submit')"
					:disabled="!canSubmit"
					:loading="form.processing"
				/>
				<UButton
					v-if="application && canWithdrawApplication && !applicationLocked"
					type="button"
					color="error"
					variant="soft"
					size="lg"
					icon="i-lucide-trash-2"
					:label="application.is_rostered ? t('applications.withdraw.action_run') : t('applications.withdraw.action_application')"
					@click.prevent="emit('withdraw')"
				/>
			</div>
		</form>
	</UCard>
</template>
