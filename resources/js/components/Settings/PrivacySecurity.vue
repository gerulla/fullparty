<script setup lang="ts">
import type { SettingsUser } from "@/Types/Settings";
import { useForm } from "@inertiajs/vue3";
import { computed } from "vue";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";

const props = defineProps<{
	user: SettingsUser
}>();

const { t } = useI18n();

const form = useForm({
	profile_visibility: props.user.profile_visibility,
	public_characters: props.user.public_characters,
	...(props.user.show_profile_achievements !== undefined && { show_profile_achievements: props.user.show_profile_achievements }),
	show_profile_groups: props.user.show_profile_groups,
	show_profile_activity: props.user.show_profile_activity,
});

const sections = ([
	{ field: 'public_characters', label: 'show_character_data' },
	{ field: 'show_profile_achievements', label: 'achievement_showcase' },
	{ field: 'show_profile_groups', label: 'featured_groups' },
	{ field: 'show_profile_activity', label: 'recent_activity' },
] as const).filter(({ field }) => props.user[field] !== undefined);

const audiences = computed(() => (['everyone', 'signed_in', 'private'] as const)
	.map(value => ({ value, label: t('settings.privacy.audience.' + value) })));

const submit = () => {
	form.post(route('settings.privacy'), { preserveScroll: true });
};

</script>

<template>
	<UCard class="w-full dark:bg-elevated/25">
		<template #header>
			<div class="flex flex-row items-center font-semibold text-md">
				<UIcon name="i-lucide-lock" class="mr-2" size="22" />
				<p>{{ t('settings.privacy.title') }}</p>
			</div>
		</template>

		<form @submit.prevent="submit" class="w-full flex flex-col items-stretch gap-4 mb-4">
			<UFormField name="profile_visibility" :label="t('settings.privacy.profile_visibility')"
				:description="t('settings.privacy.profile_visibility_description')" :error="form.errors.profile_visibility"
				class="sm:flex sm:items-center sm:justify-between sm:gap-4">
				<USelect v-model="form.profile_visibility" :items="audiences" class="w-full sm:w-52" />
			</UFormField>

			<fieldset class="min-w-0 border-t border-muted pt-3">
				<legend class="px-1 text-sm font-semibold text-highlighted">{{ t('settings.privacy.visible_sections') }}</legend>
				<div class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
					<UCheckbox v-for="section in sections" :key="section.field" v-model="form[section.field]"
						:name="section.field" :label="t('settings.privacy.' + section.label)"
						:description="t('settings.privacy.' + section.label + '_description')" />
				</div>
			</fieldset>

			<div class="flex">
				<UButton type="submit" :label="t('settings.privacy.save')" :loading="form.processing" size="lg" color="neutral" />
			</div>
		</form>


	</UCard>
</template>
