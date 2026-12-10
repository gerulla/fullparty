<script setup lang="ts">
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import { usePage } from "@inertiajs/vue3";
import type { ActivitySlotApplicationMatch } from "@/Types/ActivityRoster";
import type { RosterSquadStatus } from '@/Types/ActivityManagement';
import { localizedValue } from "@/utils/localizedValue";

const props = withDefaults(defineProps<{
	matches: ActivitySlotApplicationMatch[]
	compact?: boolean
	squadStatus?: RosterSquadStatus
}>(), {
	matches: () => [],
});

const { t, locale } = useI18n();
const squadTones = { waiting: 'text-muted', partial: 'text-info', together: 'text-success', split: 'text-error' };
const squadLabel = computed(() => props.squadStatus && t('groups.activities.management.roster.application_match.squad_' + props.squadStatus));
const page = usePage();
const fallbackLocale = computed(() => String(page.props.locale?.fallback ?? 'en'));
const matchLabel = (match: ActivitySlotApplicationMatch) => (
	localizedValue(match.label, locale.value, fallbackLocale.value) || match.key
);
</script>

<template>
	<UPopover
		v-if="matches.length > 0 || squadStatus"
		:content="{ side: 'top' }"
		arrow
		mode="hover"
		enable-touch
	>
		<span class="inline-flex items-center normal-case tracking-normal" :class="compact ? 'min-w-0 flex-wrap gap-1' : 'ml-2 gap-1.5'">
			<span
				v-for="match in matches"
				:key="match.key"
				class="inline-flex items-center gap-0.5 text-[11px] font-semibold"
				:class="match.matches ? 'text-success' : 'text-error'"
			>
				<span>{{ match.abbreviation }}</span>
				<UIcon
					:name="match.matches ? 'i-lucide-check' : 'i-lucide-x'"
					:class="compact ? 'size-2.5' : 'size-3.5'"
				/>
			</span>
            <span v-if="squadStatus" role="img" class="inline-flex items-center gap-0.5 text-[11px] font-semibold" :class="squadTones[squadStatus]" :aria-label="squadLabel" :title="squadLabel">
                <span aria-hidden="true">S</span>
                <span v-if="squadStatus === 'waiting'" aria-hidden="true">?</span>
                <UIcon v-else :name="squadStatus === 'split' ? 'i-lucide-x' : 'i-lucide-check'" :class="compact ? 'size-2.5' : 'size-3.5'" />
            </span>
		</span>

		<template #content>
			<div class="space-y-2.5 p-4">
				<p class="text-xs font-semibold text-highlighted">
					{{ t('groups.activities.management.roster.application_match.title') }}
				</p>
				<div
					v-for="match in matches"
					:key="match.key"
					class="flex items-center justify-between gap-5 text-xs"
				>
					<span class="text-muted">{{ matchLabel(match) }}</span>
					<span
						class="inline-flex shrink-0 items-center gap-1 font-medium"
						:class="match.matches ? 'text-success' : 'text-error'"
					>
						<UIcon
							:name="match.matches ? 'i-lucide-check' : 'i-lucide-x'"
							class="size-3.5"
						/>
						{{ t(match.matches
							? 'groups.activities.management.roster.application_match.matched'
							: 'groups.activities.management.roster.application_match.not_matched') }}
					</span>
				</div>
                <p v-if="squadStatus" class="max-w-60 text-xs" :class="squadTones[squadStatus]">{{ squadLabel }}</p>
			</div>
		</template>
	</UPopover>
</template>
