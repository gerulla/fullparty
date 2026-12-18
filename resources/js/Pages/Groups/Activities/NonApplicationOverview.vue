<script setup lang="ts">
import axios from "axios";
import { computed, ref, watch } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { useClipboard } from '@vueuse/core';
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import { useToast } from "@nuxt/ui/composables";
import RunOverviewContent from "@/components/Groups/Activities/RunOverviewContent.vue";
import RunOverviewLayout from "@/Layouts/RunOverviewLayout.vue";
import ActivitySelfAssignRosterBoard from "@/components/Groups/Activities/ActivitySelfAssignRosterBoard.vue";
import SelfAssignCharacterToSlotModal from "@/components/Groups/Activities/SelfAssignCharacterToSlotModal.vue";
import { isArchivedActivityStatus } from "@/utils/activityLifecycle";
import type { ActivityOverviewPermissions, AttendeeActivity, RunOverviewGroup } from "@/Types/ActivityAttendee";
import type { ActivitySlot } from "@/Types/ActivityRoster";
import type { ManualAssignmentCharacter, QueueFilterField } from "@/Types/ActivityQueue";
import type { GuestWorldOption } from '@/Types/ActivityApplications';
import type { GuestSlotRegistration, SelfAssignmentSelection } from '@/Types/GuestSlot';

defineOptions({ layout: RunOverviewLayout });

const props = defineProps<{
	group: RunOverviewGroup
	activity: AttendeeActivity
	permissions: ActivityOverviewPermissions
	secretKey?: string | null
	slotFieldDefinitions: QueueFilterField[]
	selfAssignmentCharacters: ManualAssignmentCharacter[]
	guestWorlds: GuestWorldOption[]
	guestRegistration: GuestSlotRegistration | null
}>()

const { t } = useI18n();
const page = usePage();
const toast = useToast();
const { copy, copied } = useClipboard({ legacy: true });
const registration = ref(props.guestRegistration);
const activityData = ref<AttendeeActivity>({
	...props.activity,
	slots: [...props.activity.slots],
});
const selfAssignSlot = ref<ActivitySlot | null>(null);
const isSelfAssignModalOpen = ref(false);
const isSelfAssignmentPending = ref(false);
const pendingSlotId = ref<number | null>(null);
const viewerUserId = computed<number | null>(() => {
	const userId = page.props.auth?.user?.id;

	return typeof userId === "number" ? userId : null;
});

const currentActivity = computed(() => activityData.value);
watch(() => props.activity, value => { activityData.value = { ...value, slots: [...value.slots] }; });
watch(() => props.guestRegistration, value => { registration.value = value; });
const guestSearch = computed(() => props.permissions.can_self_assign_as_guest
	? { groupSlug: props.group.slug, activityId: props.activity.id, worlds: props.guestWorlds } : undefined);

const canSelfAssign = computed(() => (
	(props.permissions.can_self_assign || props.permissions.can_self_assign_as_guest)
	&& !isArchivedActivityStatus(currentActivity.value.status)
));
const viewerAssignedSlot = computed(() => viewerUserId.value === null ? registration.value?.slot ?? null : currentActivity.value.slots.find((slot) => (
	slot.assigned_character !== null
	&& slot.assigned_character.user_id !== null
	&& slot.assigned_character.user_id === viewerUserId.value
)) ?? null);
const hasSelfAssignmentCharacters = computed(() => Boolean(guestSearch.value) || props.selfAssignmentCharacters.length > 0);
const selfAssignmentRouteParameters = computed(() => ({
	group: props.group.slug,
	activity: currentActivity.value.id,
	secretKey: props.secretKey || undefined,
}));
const initialCharacterId = computed(() => props.selfAssignmentCharacters[0]?.id ?? null);

const firstValidationErrorMessage = (error: any): string | null => {
	const errors = error?.response?.data?.errors;

	if (!errors || typeof errors !== "object") {
		return null;
	}

	for (const value of Object.values(errors)) {
		if (Array.isArray(value) && typeof value[0] === "string" && value[0].length > 0) {
			return value[0];
		}
	}

	return null;
};

const patchSlot = (updatedSlot: ActivitySlot) => {
	activityData.value = {
		...activityData.value,
		slots: activityData.value.slots.map((slot) => slot.id === updatedSlot.id ? updatedSlot : slot),
	};
};

const openSelfAssignModal = (slot: ActivitySlot) => {
	if (!canSelfAssign.value || viewerAssignedSlot.value || !hasSelfAssignmentCharacters.value) {
		return;
	}

	selfAssignSlot.value = slot;
	isSelfAssignModalOpen.value = true;
};

const closeSelfAssignModal = () => {
	isSelfAssignModalOpen.value = false;
	selfAssignSlot.value = null;
};

const confirmSelfAssign = async (payload: SelfAssignmentSelection) => {
	if (!selfAssignSlot.value || isSelfAssignmentPending.value) {
		return;
	}

	isSelfAssignmentPending.value = true;
	pendingSlotId.value = payload.slotId;

	try {
		const guest = 'guest' in payload ? payload.guest : null;
		const endpoint = guest ? 'groups.activities.guest-self-assignments.store' : 'groups.activities.self-assignments.store';
		const response = await axios.post(route(endpoint, {
			...selfAssignmentRouteParameters.value,
			slot: payload.slotId,
		}), {
			...('characterId' in payload ? { character_id: payload.characterId } : {
				guest_applicant: {
					lodestone_id: payload.guest.lodestone_id, name: payload.guest.name,
					world: payload.guest.world, datacenter: payload.guest.datacenter, avatar_url: payload.guest.avatar_url,
				},
			}),
			field_values: payload.fieldValues,
			expected_slot_state_token: selfAssignSlot.value.state_token,
		});

		patchSlot(response.data.slot);
		if (guest) {
			registration.value = response.data;
		}
		if (currentActivity.value.joining_instructions) {
			router.reload({ only: ['activity', 'guestRegistration', 'guestAccount'] });
		} else if (guest) {
			router.reload({ only: ['guestAccount'] });
		}
		closeSelfAssignModal();

		toast.add({
			title: t("general.success"),
			description: t("groups.activities.overview.self_signup.messages.assign_success"),
			color: "success",
			icon: "i-lucide-check",
		});
	} catch (error: any) {
		if (error.response?.status === 409) {
			closeSelfAssignModal();
			router.reload({ only: ['activity', 'guestRegistration'] });
		}
		toast.add({
			title: t("general.error"),
			description: firstValidationErrorMessage(error)
				?? error?.response?.data?.message
				?? t("groups.activities.overview.self_signup.messages.assign_error"),
			color: "error",
			icon: "i-lucide-octagon-alert",
		});
	} finally {
		isSelfAssignmentPending.value = false;
		pendingSlotId.value = null;
	}
};

const removeSelfFromSlot = async (target: ActivitySlot | GuestSlotRegistration) => {
	if (isSelfAssignmentPending.value) {
		return;
	}

	isSelfAssignmentPending.value = true;
	const isGuestBooking = 'manage_url' in target;
	pendingSlotId.value = isGuestBooking ? target.slot?.id ?? null : target.id;

	try {
		const response = isGuestBooking ? await axios.delete(target.manage_url)
			: await axios.delete(route("groups.activities.self-assignments.destroy", {
				...selfAssignmentRouteParameters.value, slot: target.id,
			}), { data: { expected_slot_state_token: target.state_token } });

		if (response.data.slot) patchSlot(response.data.slot);
		if (isGuestBooking) {
			registration.value = null;
		}
		if (isGuestBooking || currentActivity.value.joining_instructions) {
			router.reload({ only: ['activity', 'guestRegistration'] });
		}

		toast.add({
			title: t("general.success"),
			description: t("groups.activities.overview.self_signup.messages.remove_success"),
			color: "success",
			icon: "i-lucide-check",
		});
	} catch (error: any) {
		toast.add({
			title: t("general.error"),
			description: firstValidationErrorMessage(error)
				?? error?.response?.data?.message
				?? t("groups.activities.overview.self_signup.messages.remove_error"),
			color: "error",
			icon: "i-lucide-octagon-alert",
		});
	} finally {
		isSelfAssignmentPending.value = false;
		pendingSlotId.value = null;
	}
};
</script>

<template>
    <RunOverviewContent
        :key="currentActivity.id"
        :activity="currentActivity"
        :group="group"
        :permissions="permissions"
        :secret-key="secretKey"
        :self-assigned-slot="viewerAssignedSlot"
        :has-self-assignment-characters="hasSelfAssignmentCharacters"
    >
        <template #roster="{ activity: displayedActivity, previewingRun }">
            <UAlert v-if="registration" class="mb-4 rounded-xl" color="neutral" variant="subtle" icon="i-lucide-link"
                :title="t('groups.activities.overview.self_signup.guest.manage_title')"
                :description="t('groups.activities.overview.self_signup.guest.manage_description')">
                <template #actions>
                    <UButton color="neutral" variant="soft" :icon="copied ? 'i-lucide-check' : 'i-lucide-copy'"
                        :label="t(copied ? 'general.copied' : 'groups.activities.overview.self_signup.guest.copy')"
                        @click="copy(registration.manage_url)" />
                    <UButton v-if="registration.can_withdraw" color="error" variant="ghost" icon="i-lucide-user-minus"
                        :loading="isSelfAssignmentPending" :label="t('applications.withdraw.action_run')"
                        @click="removeSelfFromSlot(registration)" />
                </template>
            </UAlert>
            <ActivitySelfAssignRosterBoard
                :group-slug="group.slug"
                :activity="displayedActivity"
                :can-self-assign="canSelfAssign && !isArchivedActivityStatus(displayedActivity.status)"
                :preview-only="previewingRun"
                :has-characters="hasSelfAssignmentCharacters"
                :viewer-assigned-slot-id="viewerAssignedSlot?.id ?? null"
                :pending-slot-id="pendingSlotId"
                @assign="openSelfAssignModal"
                @remove="removeSelfFromSlot"
            />
        </template>
    </RunOverviewContent>

    <SelfAssignCharacterToSlotModal
        v-model:open="isSelfAssignModalOpen"
        :slot="selfAssignSlot"
        :characters="selfAssignmentCharacters"
        :guest-search="guestSearch"
        :slot-field-definitions="slotFieldDefinitions"
        :is-submitting="isSelfAssignmentPending"
        :initial-character-id="initialCharacterId"
        @confirm="confirmSelfAssign"
        @update:open="value => { if (!value) closeSelfAssignModal() }"
    />
</template>
