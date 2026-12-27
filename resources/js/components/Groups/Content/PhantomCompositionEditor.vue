<script setup lang="ts">
import type {
	PhantomCompositionEditorPayload,
	PhantomCompositionPlaceholder,
	PhantomCompositionRulePlaceholder,
	PhantomJobOption,
} from '@/Types/PhantomComposition'
import { usePhantomRuleFolders } from '@/composables/usePhantomRuleFolders'
import { usePhantomRulePresentation } from '@/composables/usePhantomRulePresentation'
import { breakpointsTailwind, useBreakpoints } from '@vueuse/core'
import PhantomRuleInbox from './PhantomRuleInbox.vue'
import PhantomRuleTable from './PhantomRuleTable.vue'
import { computed, nextTick, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import PhantomCompositionMetadataForm from './PhantomCompositionMetadataForm.vue'

const props = defineProps<{
	composition: PhantomCompositionPlaceholder | null
	isCreating: boolean
	nextRuleId: number
	phantomJobs: PhantomJobOption[]
	isSaving?: boolean
	separateMetadata?: boolean
}>()

const emit = defineEmits<{
	save: [payload: PhantomCompositionEditorPayload]
	delete: [compositionId: number]
	addRule: []
}>()

const { t } = useI18n()
const selectedTab = ref<'metadata' | 'rules' | 'summary'>('metadata')
const isDesktop = useBreakpoints(breakpointsTailwind).greaterOrEqual('xl')
const ruleInbox = ref<InstanceType<typeof PhantomRuleInbox> | null>(null)
const newRuleId = ref<number | null>(null)
const { phantomJobOptions, hasPhantomJobs, severityDisplay, selectedPhantomJob, targetJobLabel, comparisonLabel, comparisonShortLabel, ruleScopeParties, ruleScopeSummary, ruleScopePlainText } = usePhantomRulePresentation(() => props.phantomJobs)
const expandedRules = ref<Record<string, boolean>>({})
const draft = reactive<PhantomCompositionEditorPayload>({
	name: '',
	description: '',
	is_active: true,
	is_default: false,
	rules: [],
	originalRules: [],
	editor_layout: null,
})
const folders = usePhantomRuleFolders(() => draft.rules, () => !!props.isSaving)

const cloneRule = (rule: PhantomCompositionRulePlaceholder): PhantomCompositionRulePlaceholder => ({
	...rule,
	scope_parties: [...rule.scope_parties],
})

const resetDraft = () => {
	draft.name = props.isCreating ? '' : props.composition?.name ?? ''
	draft.description = props.isCreating ? '' : props.composition?.description ?? ''
	draft.is_active = props.isCreating ? true : props.composition?.is_active ?? true
	draft.is_default = props.isCreating ? false : props.composition?.is_default ?? false
	draft.rules = props.isCreating
		? []
		: (props.composition?.rules ?? []).map(cloneRule)
	draft.originalRules = props.composition?.originalRules ?? []
	folders.reset(props.composition?.editor_layout ?? null)
	expandedRules.value = {}
	newRuleId.value = null
	selectedTab.value = props.separateMetadata ? 'rules' : 'metadata'
}

watch(
	() => [props.composition?.id, props.isCreating],
	resetDraft,
	{ immediate: true },
)

const title = computed(() => {
	if (props.isCreating) {
		return t('groups.index.content.forked_tower_blood.compositions.editor.new_title')
	}

	return props.composition?.name || t('groups.index.content.forked_tower_blood.compositions.editor.untitled')
})

const canEdit = computed(() => props.isCreating || props.composition !== null)

watch(() => props.separateMetadata, separate => {
	if (separate && selectedTab.value === 'metadata') selectedTab.value = 'rules'
})

const editorTabs = computed(() => [
	...(!props.separateMetadata ? [{
		label: t('groups.index.content.forked_tower_blood.compositions.workspace.metadata_tab'),
		value: 'metadata',
		icon: 'i-lucide-file-text',
	}] : []),
	{
		label: t('groups.index.content.forked_tower_blood.compositions.editor.tabs.rules'),
		value: 'rules',
		icon: 'i-lucide-list-checks',
	},
	{
		label: t('groups.index.content.forked_tower_blood.compositions.editor.tabs.summary'),
		value: 'summary',
		icon: 'i-lucide-chart-no-axes-column',
	},
])

const summaryRequirementRows = computed(() => draft.rules.map((rule) => {
	const parties = ruleScopeParties(rule)
	const scope = ruleScopeSummary(rule)
	const job = selectedPhantomJob(rule.target_id)
	const severity = severityDisplay(rule.severity)

	return {
		key: `${rule.id}-${rule.scope}-${parties.join('|')}-${rule.target_id}`,
		scopeKey: `${rule.scope}:${parties.join('|')}`,
		scopeLabel: scope.title,
		scopeDescription: scope.description,
		itemLabel: targetJobLabel(rule.target_id),
		itemIconUrl: job?.iconUrl ?? null,
		comparisonLabel: comparisonLabel(rule.comparison),
		comparisonShortLabel: comparisonShortLabel(rule.comparison),
		targetCount: rule.target_count,
		severityLabel: severity.label,
		severityIcon: severity.icon,
		severityColor: severity.color,
		description: ruleScopePlainText(rule),
	}
}))

const groupedSummaryRequirementRows = computed(() => {
	const groups = new Map<string, {
		key: string
		label: string
		description: string
		requirements: Array<(typeof summaryRequirementRows.value)[number]>
	}>()

	for (const requirement of summaryRequirementRows.value) {
		const group = groups.get(requirement.scopeKey)

		if (group) {
			group.requirements.push(requirement)
			continue
		}

		groups.set(requirement.scopeKey, {
			key: requirement.scopeKey,
			label: requirement.scopeLabel,
			description: requirement.scopeDescription,
			requirements: [requirement],
		})
	}

	return Array.from(groups.values())
})

const nextAvailableRuleId = () => Math.max(props.nextRuleId, ...draft.rules.map(rule => rule.id + 1))

const addPlaceholderRule = (section = 0) => {
	if (props.isSaving) return
	const firstPhantomJob = phantomJobOptions.value[0]

	if (!firstPhantomJob) {
		return
	}

	const ruleId = nextAvailableRuleId()
	const rule: PhantomCompositionRulePlaceholder = {
		id: ruleId,
		label: t('groups.index.content.forked_tower_blood.compositions.editor.new_rule_label'),
		type: 'single_job_count',
		severity: 'recommended',
		scope: 'anywhere',
		scope_parties: [],
		comparison: 'at_least',
		target_count: 1,
		target_id: firstPhantomJob.value,
	}

	draft.rules.push(rule)
	folders.place(rule.id, section)
	expandedRules.value = { ...expandedRules.value, [String(ruleId)]: true }
	newRuleId.value = ruleId
	void nextTick(() => ruleInbox.value?.openRule(ruleId))

	emit('addRule')
}

const duplicateRule = (rule: PhantomCompositionRulePlaceholder) => {
	if (props.isSaving) return
	const id = nextAvailableRuleId()
	draft.rules.push({
		...cloneRule(rule),
		id,
		label: t('groups.index.content.forked_tower_blood.compositions.editor.copy_label', { label: rule.label }).slice(0, 120),
	})
	folders.place(id, folders.sectionOf(rule.id), rule.id, true)
	void nextTick(() => ruleInbox.value?.openRule(id))

	emit('addRule')
}

const removeRule = (ruleId: number) => {
	if (props.isSaving) return
	folders.detach(ruleId)
	draft.rules = draft.rules.filter(rule => rule.id !== ruleId)
	delete expandedRules.value[String(ruleId)]
	if (newRuleId.value === ruleId) newRuleId.value = null
}

const updateRule = (rule: PhantomCompositionRulePlaceholder) => {
    if (props.isSaving) return
    const index = draft.rules.findIndex(item => item.id === rule.id)
    if (index !== -1) draft.rules[index] = cloneRule(rule)
    if (newRuleId.value === rule.id) newRuleId.value = null
}

const save = () => {
	if (!canEdit.value || draft.name.trim() === '') {
		return
	}

	emit('save', {
		name: draft.name.trim(),
		description: draft.description.trim(),
		is_active: draft.is_active,
		is_default: draft.is_default,
		rules: draft.rules.map(cloneRule),
		originalRules: draft.originalRules,
		editor_layout: folders.layout(),
	})
}
</script>

<template>
	<div class="grid min-w-0 items-start gap-4" :class="separateMetadata && canEdit ? 'grid-cols-[minmax(0,1fr)_18rem]' : 'grid-cols-1'">
	<section class="min-w-0 min-h-96 overflow-clip rounded-lg border border-default bg-elevation-1 shadow-sm dark:bg-elevation-2 dark:shadow-none">
		<div v-if="!canEdit" class="flex min-h-96 flex-col items-center justify-center px-6 text-center">
			<UIcon name="i-lucide-panel-right-open" class="size-7 text-muted" />
			<p class="mt-3 text-sm font-medium">
				{{ t('groups.index.content.forked_tower_blood.compositions.editor.no_selection') }}
			</p>
		</div>

		<template v-else>
			<header class="flex flex-wrap items-center justify-between gap-3 border-b border-default px-5 py-4">
				<div class="min-w-0">
					<p class="text-xs font-semibold uppercase tracking-[0.16em] text-muted">
						{{ t('groups.index.content.forked_tower_blood.compositions.editor.title') }}
					</p>
					<h2 class="mt-1 break-words text-lg font-semibold">
						{{ title }}
					</h2>
				</div>

				<div class="flex flex-wrap items-center gap-2">
					<UButton
						v-if="composition && !isCreating"
						color="error"
						variant="ghost"
						icon="i-lucide-trash-2"
						:label="t('general.delete')"
						:disabled="isSaving"
						:ui="{ base: 'rounded-md' }"
						@click="emit('delete', composition.id)"
					/>
					<UButton
						icon="i-lucide-save"
						v-if="isDesktop || selectedTab !== 'rules'"
						:label="t('general.save')"
						:loading="isSaving"
						:disabled="isSaving || draft.name.trim() === ''"
						:ui="{ base: 'rounded-md' }"
						@click="save"
					/>
				</div>
			</header>

			<div class="border-b border-default px-5 py-3">
				<UTabs
					v-model="selectedTab"
					:items="editorTabs"
					:content="false"
					variant="link"
					class="w-full"
					:ui="{ trigger: 'min-w-0 flex-1 justify-center px-1 sm:flex-none sm:px-3', leadingIcon: 'hidden sm:block', label: 'text-xs sm:text-sm' }"
				/>
			</div>

			<div>
				<section v-if="selectedTab === 'metadata'" class="space-y-5 p-5">
					<div>
						<h3 class="font-semibold">
							{{ t('groups.index.content.forked_tower_blood.compositions.editor.basics_title') }}
						</h3>
						<p class="text-sm text-muted">
							{{ t('groups.index.content.forked_tower_blood.compositions.editor.basics_description') }}
						</p>
					</div>

					<PhantomCompositionMetadataForm v-model:name="draft.name" v-model:description="draft.description" v-model:active="draft.is_active" v-model:default="draft.is_default" :disabled="isSaving" />
				</section>

                <section v-else-if="selectedTab === 'rules' && !isDesktop" class="p-3 sm:p-5">
                    <PhantomRuleInbox ref="ruleInbox" :key="isCreating ? 'new' : composition?.id" :rules="folders.orderedRules" :folders="folders" :phantom-jobs="phantomJobs" :disabled="isSaving" :new-rule-id="newRuleId"
                        @add="addPlaceholderRule" @update="updateRule" @duplicate="duplicateRule" @remove="removeRule" />
                </section>
				<section v-else-if="selectedTab === 'rules'" class="space-y-5 p-5">
					<div class="flex flex-wrap items-start justify-between gap-3">
						<div>
							<h3 class="font-semibold">
								{{ t('groups.index.content.forked_tower_blood.compositions.editor.rules_title') }}
							</h3>
							<p class="text-sm text-muted">
								{{ t('groups.index.content.forked_tower_blood.compositions.editor.rules_description') }}
							</p>
						</div>

                        <div class="flex flex-wrap gap-2">
                            <UButton color="neutral" variant="outline" icon="i-lucide-folder-plus" class="rounded-md"
                                :label="t('groups.index.content.forked_tower_blood.compositions.editor.folders.add')"
                                :disabled="isSaving || folders.sections.length > 100" @click="folders.addFolder" />
                            <UButton color="neutral" variant="subtle" icon="i-lucide-plus" class="rounded-md"
                                :label="t('groups.index.content.forked_tower_blood.compositions.editor.add_rule')"
                                :disabled="isSaving || !hasPhantomJobs" @click="addPlaceholderRule()" />
                        </div>
                    </div>

                    <PhantomRuleTable v-if="draft.rules.length || folders.hasFolders" v-model:expanded="expandedRules"
                        :folders="folders" :phantom-jobs="phantomJobs" :disabled="isSaving" :new-rule-id="newRuleId"
                        @add="addPlaceholderRule" @update="updateRule" @duplicate="duplicateRule" @remove="removeRule" />

					<div v-else class="rounded-lg border border-dashed border-default px-4 py-8 text-center">
						<p class="text-sm font-medium">
							{{ t('groups.index.content.forked_tower_blood.compositions.editor.no_rules_title') }}
						</p>
						<p class="mt-1 text-xs text-muted">
							{{ t('groups.index.content.forked_tower_blood.compositions.editor.no_rules_description') }}
						</p>
					</div>
				</section>

				<section v-else class="space-y-4 p-5">
					<div class="flex flex-wrap items-start justify-between gap-3">
						<div>
							<p class="text-xs font-semibold uppercase tracking-[0.16em] text-muted">
								{{ t('groups.index.content.forked_tower_blood.compositions.editor.summary_eyebrow') }}
							</p>
							<h3 class="mt-1 font-semibold">
								{{ t('groups.index.content.forked_tower_blood.compositions.editor.summary_title') }}
							</h3>
							<p class="mt-1 text-sm text-muted">
								{{ t('groups.index.content.forked_tower_blood.compositions.editor.summary_description') }}
							</p>
						</div>

						<UBadge
							color="neutral"
							variant="subtle"
							size="sm"
							:label="t('groups.index.content.forked_tower_blood.compositions.editor.summary.requirements_count', {
								count: summaryRequirementRows.length,
							})"
							:ui="{ base: 'rounded-md' }"
						/>
					</div>

					<div v-if="groupedSummaryRequirementRows.length" class="grid gap-2">
						<div
							v-for="group in groupedSummaryRequirementRows"
							:key="group.key"
							class="flex flex-col gap-2 rounded-lg border border-default bg-elevation-2 dark:bg-elevation-3 px-3 py-2"
						>
							<div class="flex flex-wrap items-start justify-between gap-2">
								<div class="min-w-0">
									<p class="truncate text-xs font-semibold uppercase tracking-wide text-toned">
										{{ group.label }}
									</p>
									<p class="mt-1 whitespace-normal break-words text-xs leading-5 text-muted">
										{{ group.description }}
									</p>
								</div>

								<UBadge
									color="neutral"
									variant="subtle"
									size="sm"
									:label="t('groups.index.content.forked_tower_blood.compositions.editor.summary.requirements_count', {
										count: group.requirements.length,
									})"
									:ui="{ base: 'rounded-md' }"
								/>
							</div>

							<div class="flex flex-wrap gap-2">
								<div
									v-for="requirement in group.requirements"
									:key="requirement.key"
									class="inline-flex min-w-0 items-center gap-2 rounded-lg border border-default bg-elevation-2 dark:bg-elevation-3 px-2.5 py-1.5"
								>
									<div class="grid size-5 shrink-0 place-items-center text-muted">
										<img
											v-if="requirement.itemIconUrl"
											:src="requirement.itemIconUrl"
											:alt="t('general.image_alt.icon', { name: requirement.itemLabel })"
											class="size-5 object-contain"
										>
										<span v-else class="text-[0.55rem] font-semibold">
											PJ
										</span>
									</div>

									<span class="truncate text-xs font-medium text-toned">
										{{ requirement.itemLabel }}
									</span>

									<UBadge
										color="neutral"
										variant="subtle"
										size="sm"
										:label="`${requirement.comparisonShortLabel} ${requirement.targetCount}`"
										:ui="{ base: 'rounded-md' }"
									/>

									<UBadge
										:color="requirement.severityColor"
										variant="soft"
										size="sm"
										:label="requirement.severityLabel"
										:ui="{ base: 'rounded-md' }"
									/>
								</div>
							</div>
						</div>
					</div>

					<div v-else class="rounded-lg border border-dashed border-default px-4 py-8 text-center">
						<p class="text-sm font-medium">
							{{ t('groups.index.content.forked_tower_blood.compositions.editor.no_rules_title') }}
						</p>
						<p class="mt-1 text-xs text-muted">
							{{ t('groups.index.content.forked_tower_blood.compositions.editor.no_rules_description') }}
						</p>
					</div>
				</section>
			</div>            <div v-if="!isDesktop && selectedTab === 'rules'" class="sticky bottom-0 z-10 border-t border-default bg-elevation-1 p-3 dark:bg-elevation-2">
                <UButton block icon="i-lucide-save" :label="t('general.save')" :loading="isSaving" :disabled="isSaving || !draft.name.trim()" class="min-h-11 rounded-md" @click="save" />
            </div>
		</template>
	</section>
	<aside v-if="separateMetadata && canEdit" class="sticky top-20 min-w-0 rounded-lg border border-default bg-elevation-1 p-5 shadow-sm dark:bg-elevation-2 dark:shadow-none">
		<h2 class="flex items-center gap-2 text-lg font-semibold"><UIcon name="i-lucide-settings" class="size-5 shrink-0" />{{ t('groups.index.content.forked_tower_blood.compositions.workspace.details') }}</h2>
		<p class="mt-1 mb-5 text-sm text-muted">{{ t('groups.index.content.forked_tower_blood.compositions.editor.basics_description') }}</p>
		<PhantomCompositionMetadataForm v-model:name="draft.name" v-model:description="draft.description" v-model:active="draft.is_active" v-model:default="draft.is_default" :disabled="isSaving" />
	</aside>
	</div>
</template>
