<script setup lang="ts">
import { computed, nextTick, provide, ref, shallowRef, watch } from 'vue'
import { breakpointsTailwind, useBreakpoints } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import { useAssignmentSheetGestures } from '@/composables/useAssignmentSheetGestures'
import UModal from '@nuxt/ui/components/Modal.vue'
import USlideover from '@nuxt/ui/components/Slideover.vue'
import RosterAssignmentPicker from './RosterAssignmentPicker.vue'
import HolsterPickerContent from './HolsterPickerContent.vue'
import { openAssignmentPicker, type AssignmentPickerRequest } from './rosterAssignmentPicker'

const props = defineProps<{
    slideover?: boolean
    title: string
    groupLabel: string
    slotLabel: string
    position?: number
    personLabel: string
    name: string
    avatar?: string | null
    details: string
    legacyDetails: string
    locked?: boolean
    submitLabel: string
    editing?: boolean
    canSubmit: boolean
    submitting?: boolean
}>()
const open = defineModel<boolean>('open', { required: true })
defineEmits<{ confirm: [] }>()
const { t } = useI18n()
const bottom = useBreakpoints(breakpointsTailwind).smaller('xl')
const picker = shallowRef<AssignmentPickerRequest | null>(null)
const inPicker = ref(false)
const visit = ref(0)
const backButton = ref<HTMLButtonElement | null>(null)

provide(openAssignmentPicker, async request => {
    picker.value = request
    visit.value++
    inPicker.value = true
    await nextTick()
    backButton.value?.focus({ preventScroll: true })
})

async function backToAssignment() {
    const trigger = picker.value?.trigger
    if (picker.value?.kind === 'holster') picker.value.planner.open.value = false
    inPicker.value = false
    await nextTick()
    trigger?.focus({ preventScroll: true })
}

function choose(value: string | string[]) {
    if (picker.value?.kind !== 'options' || picker.value.field.disabled) return
    picker.value.select(value)
    if (!picker.value.field.multiple) backToAssignment()
}

function escapePicker(event: KeyboardEvent) {
    if (!inPicker.value) return
    event.preventDefault()
    backToAssignment()
}

const { pull, reset, listeners } = useAssignmentSheetGestures(() => inPicker.value, backToAssignment, () => { open.value = false })
const sheetContent = computed(() => ({
    onEscapeKeyDown: escapePicker,
    ...(bottom.value ? listeners : {}),
    style: {
        touchAction: bottom.value && inPicker.value ? 'pan-y pinch-zoom' : undefined,
        translate: bottom.value && pull.value ? '0 ' + pull.value + 'px' : undefined,
    },
}))

watch(bottom, reset)
watch([open, () => props.slotLabel], () => {
    if (open.value) {
        reset()
        inPicker.value = false
        picker.value = null
    }
})
const destination = computed(() => {
    if (!props.slideover || props.groupLabel === props.slotLabel) return props.slotLabel
    const seat = props.slotLabel === `${props.groupLabel} ${props.position}`
        ? t('groups.activities.management.assignment_sheet.slot_number', { number: props.position })
        : props.slotLabel
    return [props.groupLabel, seat].filter(Boolean).join(' · ')
})
const sheetUi = computed(() => ({
    overlay: 'bg-black/45',
    content: [
        'divide-y-0 bg-elevation-1 shadow-2xl dark:bg-elevation-2 dark:[--ui-primary:var(--color-brand-400)]',
        bottom.value ? 'mx-auto h-[92dvh] max-h-[92dvh] w-full max-w-2xl rounded-t-2xl' : 'max-w-[32rem] rounded-s-2xl',
        bottom.value && !pull.value && 'motion-safe:transition-[translate] motion-safe:duration-200',
    ],
    header: 'relative shrink-0 px-5 pt-7 pb-4 pe-16 sm:px-7 sm:pe-16 sm:pt-8',
    wrapper: 'flex min-w-0 flex-col gap-1',
    description: 'order-first mt-0 text-sm font-medium text-toned',
    title: 'text-2xl leading-tight font-semibold tracking-tight text-highlighted',
    close: 'end-4 top-5 rounded-lg sm:end-6 sm:top-6',
    body: 'relative grid min-h-0 flex-1 grid-rows-[minmax(0,1fr)] overflow-hidden p-0 sm:p-0',
    footer: inPicker.value && (picker.value?.kind === 'holster' || !picker.value?.field.multiple) ? 'hidden' : 'shrink-0 border-t border-default px-5 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))] sm:px-7',
}))
</script>

<template>
    <component :is="slideover ? USlideover : UModal" v-model:open="open" :title="inPicker && picker ? picker.field.label : title" :description="destination"
        v-bind="slideover ? { side: bottom ? 'bottom' : 'right', content: sheetContent } : {}"
        :ui="slideover ? sheetUi : { content: 'sm:max-w-2xl', body: 'max-h-[calc(100dvh-12rem)] overflow-y-auto' }">
        <template v-if="slideover && bottom && !inPicker" #actions>
            <span aria-hidden="true" class="pointer-events-none absolute start-1/2 top-2 h-1 w-10 -translate-x-1/2 rounded-full bg-accented" />
        </template>
        <template v-if="inPicker" #description>
            <button ref="backButton" type="button" class="inline-flex min-h-8 items-center gap-1.5 rounded-md text-sm font-medium hover:text-highlighted focus-visible:outline-2 focus-visible:outline-primary"
                :aria-label="t('general.back')" @click="backToAssignment">
                <UIcon name="i-lucide-arrow-left" class="size-4" />{{ destination }}
            </button>
        </template>
        <template #body>
            <div class="space-y-5" :class="slideover && ['assignment-pane', inPicker && 'assignment-pane--previous']" :inert="inPicker" :aria-hidden="inPicker || undefined">
                <slot v-if="!slideover" name="preferences" />
                <div v-if="!slideover" class="grid gap-4 md:grid-cols-2">
                    <div v-for="item in [[personLabel, name, legacyDetails], [t('groups.activities.management.roster.title'), groupLabel, slotLabel]]"
                        :key="item[0]" class="border border-default bg-default/60 p-4">
                        <p class="text-xs uppercase tracking-[0.12em] text-muted">{{ item[0] }}</p>
                        <p class="mt-2 font-medium text-toned">{{ item[1] }}</p>
                        <p class="text-sm text-muted">{{ item[2] }}</p>
                    </div>
                </div>
                <div v-else-if="locked || !$slots.picker" class="rounded-xl bg-elevated/60 p-4 ring ring-inset ring-default">
                    <div class="flex items-center justify-between gap-3">
                        <UUser :name="name" :description="details" :avatar="{ src: avatar || undefined, alt: name }" size="xl"
                            :ui="{ wrapper: 'min-w-0 wrap-anywhere', name: 'text-lg font-semibold leading-tight', description: 'mt-1 text-sm text-toned' }" />
                        <UIcon v-if="locked" name="i-lucide-lock-keyhole" class="size-5 shrink-0 text-muted" />
                    </div>
                    <p v-if="$slots.identityNote" class="mt-3 flex items-start gap-2 border-t border-default pt-3 text-sm leading-5 text-toned">
                        <UIcon name="i-lucide-info" class="mt-0.5 size-4 shrink-0 text-muted" />
                        <span><slot name="identityNote" /></span>
                    </p>
                </div>
                <slot v-if="!slideover || !locked" name="picker" />
                <slot />
                <slot v-if="slideover" name="preferences" />
            </div>
            <div v-if="picker" class="assignment-pane" :class="{ 'assignment-pane--next': !inPicker, 'assignment-pane--holster': picker.kind === 'holster', 'touch-pan-y touch-pinch-zoom': bottom }" :inert="!inPicker" :aria-hidden="!inPicker || undefined">
                <HolsterPickerContent v-if="picker.kind === 'holster'" :key="visit" class="assignment-picker" embedded
                    :planner="picker.planner" :multiple="picker.field.multiple" :disabled="picker.field.disabled" @close="backToAssignment" />
                <RosterAssignmentPicker v-else-if="inPicker || !picker.field.allowTentative" :key="visit" v-bind="picker.field" @update:model-value="choose" />
            </div>
        </template>
        <template #footer>
            <UButton v-if="inPicker && picker?.kind === 'options' && picker.field.multiple" block size="lg" class="min-h-11 rounded-lg" icon="i-lucide-check"
                :label="t('groups.activities.management.assignment_sheet.done')" @click="backToAssignment" />
            <div v-else-if="!inPicker" class="flex w-full items-center gap-3" :class="slideover ? '' : 'justify-end'">
                <UButton color="neutral" :variant="slideover ? 'outline' : 'ghost'" :size="slideover ? 'lg' : 'md'"
                    :class="{ 'min-h-11 justify-center rounded-lg px-5': slideover }" :label="t('general.cancel')" @click="open = false" />
                <UButton color="primary" :size="slideover ? 'lg' : 'md'" :icon="editing ? 'i-lucide-check' : 'i-lucide-user-plus'"
                    :class="{ 'min-h-11 flex-1 justify-center rounded-lg font-semibold': slideover }" :loading="submitting"
                    :disabled="!canSubmit" :label="submitLabel" @click="$emit('confirm')" />
            </div>
        </template>
    </component>
</template>

<style scoped>
.assignment-pane {
    min-width: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: .25rem clamp(1.25rem, 3vw, 1.75rem) 1.5rem;
    transition: transform 230ms cubic-bezier(.22,.7,.25,1), opacity 200ms ease;
}
.assignment-pane--previous, .assignment-pane--next {
    position: absolute;
    inset: 0;
    opacity: 0;
}
.assignment-pane--holster { overflow: hidden; padding: 0; }
.assignment-pane--previous { transform: translateX(-100%); }
.assignment-pane--next { transform: translateX(100%); }
@starting-style {
    .assignment-pane:has(> .assignment-picker) { transform: translateX(100%); opacity: 0; }
}
@media (prefers-reduced-motion: reduce) {
    .assignment-pane { transition: none; }
}
</style>
