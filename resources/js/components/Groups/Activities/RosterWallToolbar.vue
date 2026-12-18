<script setup lang="ts">
import { computed, onMounted, ref, useId, useTemplateRef, watch } from 'vue'
import { createReusableTemplate, useResizeObserver } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import { useRunOverviewPreferences } from '@/composables/useRunOverviewPreferences'

type View = 'party' | 'role' | 'list'
const props = defineProps<{
    presets: { value: string; label: string }[]
    showComposition: boolean
    hideView?: boolean
    canManageSeries: boolean
    canEdit: boolean
    canCopy: boolean
    canMarkRaidLeaders: boolean
    isMarkingRaidLeaders: boolean
}>()
const emit = defineEmits<{ markRaidLeaders: []; edit: []; copy: []; overview: []; duplicate: []; recurring: [] }>()
const view = defineModel<View>('view', { required: true })
const numbered = defineModel<boolean>('numbered', { required: true })
const preset = defineModel<string | number>('preset', { required: true })
const { t } = useI18n()
const { plainDpsEnabled } = useRunOverviewPreferences()
const board = 'groups.activities.overview.board.'
const management = 'groups.activities.management.'
const wall = management + 'wall.'
const views = ['party', 'role', 'list'] as const
const viewIcons = { party: 'i-lucide-users', role: 'i-lucide-shield', list: 'i-lucide-list' }
const viewItems = computed(() => views.map(value => ({ value, label: t(management + 'controls.' + value), icon: viewIcons[value] })))
const presets = computed(() => [{ value: 0, label: t(board + 'composition.none') }, ...props.presets])
const actions = {
    raidLeaders: { label: management + 'mark_raid_leaders', icon: 'i-lucide-crown', run: () => emit('markRaidLeaders') },
    edit: { label: 'groups.activities.context_menu.edit_run', icon: 'i-lucide-pencil', run: () => emit('edit') },
    copy: { label: 'groups.activities.application.confirmation.copy_link', icon: 'i-lucide-link', run: () => emit('copy') },
    overview: { label: management + 'view_overview', icon: 'i-lucide-eye', run: () => emit('overview') },
    duplicate: { label: management + 'duplicate_run', icon: 'i-lucide-copy-plus', run: () => emit('duplicate') },
    recurring: { label: management + 'recurring_options', icon: 'i-lucide-repeat-2', run: () => emit('recurring') },
}
type Control = 'composition' | 'numbered' | 'colors' | keyof typeof actions | 'view'
const displayControls = computed<Control[]>(() => props.showComposition ? ['composition', 'numbered', 'colors'] : ['numbered', 'colors'])
const runControls = computed<Control[]>(() => (Object.keys(actions) as (keyof typeof actions)[]).filter(key =>
    (key !== 'recurring' || props.canManageSeries) && (key !== 'edit' || props.canEdit) && (key !== 'copy' || props.canCopy)))
const groups = computed(() => [
    { label: t(wall + 'roster_display'), controls: displayControls.value },
    { label: t(wall + 'run_actions'), controls: runControls.value },
    { label: t(wall + 'view_as'), controls: ['view'] as Control[] },
])
const controls = computed<Control[]>(() => [
    'raidLeaders', ...displayControls.value, ...runControls.value.filter(key => key !== 'raidLeaders'), ...(props.hideView ? [] : ['view'] as const),
])
const [DefineControl, ToolbarControl] = createReusableTemplate<{ control: Control; inPanel: boolean }>()
const row = useTemplateRef<HTMLElement>('row')
const more = useTemplateRef<HTMLElement>('more')
const entries = useTemplateRef<HTMLElement[]>('entries')
const visibleCount = ref(0)
const expanded = ref(false)
const panelId = useId()
const overflow = computed(() => new Set(controls.value.slice(visibleCount.value)))
const panelGroups = computed(() => groups.value.map(group => ({
    ...group, controls: group.controls.filter(key => overflow.value.has(key)),
})).filter(group => group.controls.length))

// Measure translated controls at their natural width. The Assignments sidebar also
// changes the available space without changing the viewport breakpoint.
function fitControls() {
    if (!row.value?.clientWidth || !more.value) return
    const widths = Array.from(row.value.querySelectorAll<HTMLElement>('[data-toolbar-control]'), el => el.offsetWidth)
    const gap = parseFloat(getComputedStyle(row.value).columnGap) || 0
    const rowWidth = row.value.clientWidth
    let used = widths.reduce((total, width) => total + width + gap, 0) - gap
    let count = widths.length
    if (used > rowWidth) {
        used += gap + more.value.offsetWidth
        while (count && used > rowWidth) used -= widths[--count] + gap
    }
    visibleCount.value = count
    if (count === widths.length) expanded.value = false
}

useResizeObserver(computed(() => [row.value, more.value, ...(entries.value ?? [])].filter((el): el is HTMLElement => !!el)), fitControls)
watch(controls, fitControls, { flush: 'post' })
onMounted(fitControls)

function closePanel() {
    if (!expanded.value) return
    expanded.value = false
    more.value?.querySelector('button')?.focus()
}
</script>

<template>
    <DefineControl v-slot="{ control, inPanel }">
        <label v-if="control === 'composition'" class="flex items-center justify-between gap-2 text-sm font-medium text-toned">
            {{ t(board + 'composition.label') }}
            <USelect v-model="preset" :items="presets" :disabled="!props.presets.length" :aria-label="t(board + 'composition.label')"
                size="sm" class="rounded-md" :class="inPanel ? 'w-36' : 'w-28'" :ui="{ itemLabel: 'whitespace-normal' }" />
        </label>
        <USwitch v-else-if="control === 'numbered' || control === 'colors'"
            :model-value="control === 'numbered' ? numbered : !plainDpsEnabled"
            :label="t(control === 'numbered' ? board + 'party_label_mode' : wall + 'dps_colors')"
            :description="inPanel ? t(control === 'numbered' ? board + 'view_hints.parties' : wall + 'dps_hint') : undefined"
            :size="inPanel ? 'md' : 'sm'" :ui="inPanel ? { root: 'w-full flex-row-reverse justify-between gap-4', wrapper: 'ms-0 flex-1', label: 'font-medium', description: 'text-xs' } : { label: 'font-medium' }"
            @update:model-value="control === 'numbered' ? numbered = $event : plainDpsEnabled = !$event" />
        <template v-else-if="control === 'view'">
            <div v-if="inPanel" class="grid grid-cols-3 gap-1 rounded-lg bg-elevation-2 p-1 dark:bg-elevation-4" role="group" :aria-label="t(wall + 'view_as')">
                <UButton v-for="item in viewItems" :key="item.value" :icon="item.icon" :label="item.label" size="sm"
                    class="min-h-9 justify-center rounded-md" :color="view === item.value ? 'primary' : 'neutral'"
                    :variant="view === item.value ? 'soft' : 'ghost'" :aria-pressed="view === item.value" @click="view = item.value" />
            </div>
            <USelect v-else v-model="view" :items="viewItems" :icon="viewIcons[view]" :aria-label="t(wall + 'view_as')" size="sm" class="rounded-md" />
        </template>
        <UButton v-else :icon="actions[control].icon" :label="t(actions[control].label)"
            :disabled="!actions[control].run || (control === 'raidLeaders' && !canMarkRaidLeaders)"
            :loading="control === 'raidLeaders' && isMarkingRaidLeaders"
            color="neutral" :variant="inPanel ? 'soft' : 'ghost'" size="sm"
            :ui="inPanel ? { label: 'whitespace-normal' } : undefined"
            class="rounded-md" :class="inPanel ? 'min-h-10 w-full justify-start text-start' : 'whitespace-nowrap'"
            @click="expanded = false; actions[control].run?.()" />
    </DefineControl>

    <div class="@container mt-3" @keydown.esc="closePanel">
        <div ref="row" class="relative flex min-w-0 items-center gap-2" role="group" :aria-label="t(management + 'roster.title')">
            <div v-for="(key, index) in controls" :key="key" ref="entries" :data-toolbar-control="key"
                class="w-max shrink-0" :class="{ 'unpacked': index >= visibleCount, 'ms-auto': key === 'view' && !overflow.size }"
                :inert="index >= visibleCount">
                <ToolbarControl :control="key" :in-panel="false" />
            </div>
            <div ref="more" class="ms-auto w-max shrink-0" :class="{ unpacked: !overflow.size }" :inert="!overflow.size">
                <UButton color="neutral" :variant="expanded ? 'soft' : 'outline'" size="sm" icon="i-lucide-sliders-horizontal"
                    :label="t(board + 'view_options')" :aria-label="t(board + 'view_options')" :aria-controls="panelId" :aria-expanded="expanded"
                    class="min-h-9 min-w-9 justify-center rounded-lg" trailing-icon="i-lucide-chevron-down"
                    :ui="{ label: 'hidden @xs:inline', trailingIcon: ['hidden @xs:inline-block', expanded && 'rotate-180'] }"
                    @click="expanded = !expanded" />
            </div>
        </div>
        <Transition name="roster-options">
            <div v-if="expanded && overflow.size" :id="panelId" class="options-panel ms-auto mt-2 max-w-4xl rounded-xl bg-elevation-1 p-4 shadow-sm ring-1 ring-elevation-3 dark:bg-elevation-3 dark:ring-elevation-5">
                <section v-for="group in panelGroups" :key="group.label" class="min-w-0">
                    <h3 class="mb-2 text-sm font-semibold text-highlighted">{{ group.label }}</h3>
                    <div class="grid gap-2" :class="group.controls.some(key => key in actions) ? 'actions-grid' : 'max-w-sm'">
                        <ToolbarControl v-for="key in group.controls" :key="key" :control="key" :in-panel="true" />
                    </div>
                </section>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.unpacked { position: absolute; inset-inline-start: 0; visibility: hidden; }
.options-panel { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: 1.25rem 1.75rem; }
.actions-grid { grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr)); }
.roster-options-enter-active, .roster-options-leave-active { transition: opacity 140ms ease, transform 140ms ease; }
.roster-options-enter-from, .roster-options-leave-to { opacity: 0; transform: translateY(-4px); }
@media (prefers-reduced-motion: reduce) {
    .roster-options-enter-active, .roster-options-leave-active { transition: none; }
}
</style>
