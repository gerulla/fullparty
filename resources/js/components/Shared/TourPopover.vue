<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, useId, useTemplateRef, watch } from 'vue'
import { autoUpdate } from '@floating-ui/dom'
import { useScrollLock } from '@vueuse/core'
import { useI18n } from 'vue-i18n'

const props = defineProps<{
    step: string
    target: string
    include?: string
    index: number
    count: number
    title: string
    description: string
}>()
const emit = defineEmits<{ next: []; back: []; skip: [] }>()
const { t } = useI18n()
const dialog = useTemplateRef('dialog')
const card = useTemplateRef('card')
const titleId = useId()
const focusStyle = ref<Record<string, string>>()
const cardStyle = ref<Record<string, string>>()
const side = ref<'right' | 'left' | 'bottom' | 'top'>('bottom')
const locked = useScrollLock(document.documentElement)
const clamp = (n: number, min: number, max: number) => Math.max(min, Math.min(n, max))
let stopTracking: (() => void) | undefined
let originalScroll = 0

function position(target: HTMLElement) {
    if (!card.value) return
    const pad = 14
    const gap = 20
    const vw = document.documentElement.clientWidth
    const vh = window.innerHeight
    const { offsetWidth: width, offsetHeight: height } = card.value
    let rect = target.getBoundingClientRect()
    if (!target.closest('[data-run-search-header]')) {
        const header = document.querySelector('[data-run-search-header]')?.getBoundingClientRect().bottom ?? 0
        const fitsBeside = Math.max(rect.left, vw - rect.right) >= width + pad + gap + 5
        const below = fitsBeside ? gap : height + gap + pad
        if (rect.top < header + 12 || rect.bottom > vh - below && rect.top > header + 25) {
            window.scrollBy({ top: rect.top - header - 24, behavior: 'instant' })
            rect = target.getBoundingClientRect()
        }
    }
    const extra = props.include && document.querySelector(props.include)?.getBoundingClientRect()
    const left = Math.max(4, rect.left - 5)
    const right = Math.min(vw - 4, rect.right + 5)
    const top = Math.max(4, (extra ? Math.min(extra.top, rect.top) : rect.top) - 5)
    const bottom = Math.min(vh - 4, rect.bottom + 5)
    const room = width + pad + gap
    side.value = vw - right >= room ? 'right' : left >= room ? 'left'
        : vh - bottom >= height + gap + pad || top < height + gap + pad ? 'bottom' : 'top'
    const beside = side.value === 'left' || side.value === 'right'
    const centerX = (left + right) / 2
    const centerY = (top + bottom) / 2
    const x = clamp(beside ? (side.value === 'left' ? left - width - gap : right + gap)
        : centerX - width / 2, pad, vw - width - pad)
    const y = clamp(beside ? centerY - height / 2
        : side.value === 'top' ? top - height - gap : bottom + gap, pad, vh - height - pad)
    // On short screens keep the heading and first rows in view above the guide.
    const end = side.value === 'bottom' ? Math.min(bottom, y - gap) : bottom
    focusStyle.value = { left: left + 'px', top: top + 'px', width: right - left + 'px', height: Math.max(0, end - top) + 'px' }
    cardStyle.value = {
        left: x + 'px', top: y + 'px',
        '--arrow': (beside ? clamp(centerY - y, 24, height - 24) : clamp(centerX - x, 24, width - 24)) + 'px',
    }
}

async function follow() {
    stopTracking?.()
    await nextTick()
    if (!card.value) return
    const target = document.querySelector<HTMLElement>(props.target)
    if (!target) {
        focusStyle.value = undefined
        cardStyle.value = undefined
        return
    }
    stopTracking = autoUpdate(target, card.value, () => position(target))
}

onMounted(() => {
    originalScroll = window.scrollY
    dialog.value?.showModal()
    locked.value = true
    void follow()
})
watch(() => props.step, follow, { flush: 'post' })
onBeforeUnmount(() => {
    stopTracking?.()
    locked.value = false
    dialog.value?.close()
    window.scrollTo({ top: originalScroll, behavior: 'instant' })
})
</script>

<template>
    <Teleport to="body">
        <dialog ref="dialog" :aria-labelledby="titleId" class="tour-dialog fixed inset-0 m-0 h-dvh max-h-none w-full max-w-none overflow-hidden bg-transparent p-0 font-inter text-default"
            @cancel.prevent="emit('skip')" @keydown.right.prevent="emit('next')"
            @keydown.left.prevent="index > 0 && emit('back')">
            <div aria-hidden="true" class="tour-focus absolute rounded-2xl" :style="focusStyle" />
            <section ref="card" :style="cardStyle" :data-side="side"
                class="tour-card absolute w-[min(22rem,calc(100%-1.75rem))] rounded-2xl bg-elevation-1 shadow-2xl ring-1 ring-default dark:bg-elevation-4">
                <div class="max-h-[calc(100dvh-1.75rem)] overflow-y-auto rounded-2xl p-5">
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <span class="text-xs font-semibold tabular-nums text-brand-700 dark:text-brand-300">
                            {{ t('dashboard.onboarding.step_count', { current: index + 1, total: count }) }}
                        </span>
                        <button v-if="index < count - 1" type="button" class="cursor-pointer rounded text-sm text-muted hover:text-highlighted"
                            @click="emit('skip')">{{ t('medas_tour.skip') }}</button>
                    </div>
                    <div aria-live="polite" aria-atomic="true">
                        <h2 :id="titleId" class="text-lg font-semibold tracking-tight text-highlighted">{{ title }}</h2>
                        <p class="mt-1.5 text-sm/6 text-toned">{{ description }}</p>
                    </div>
                    <div class="mt-5 flex items-center justify-between gap-2">
                        <UButton v-if="index > 0" color="neutral" variant="ghost" icon="i-lucide-arrow-left" class="min-h-10 rounded-full"
                            :label="t('general.back')" @click="emit('back')" />
                        <UButton autofocus color="neutral" :trailing-icon="index === count - 1 ? 'i-lucide-check' : 'i-lucide-arrow-right'"
                            :label="index === count - 1 ? t('medas_tour.finish') : t('general.continue')"
                            class="ms-auto min-h-10 rounded-full bg-brand-700 px-4 font-semibold text-white hover:bg-brand-800 dark:bg-brand-400 dark:text-neutral-950 dark:hover:bg-brand-300"
                            @click="emit('next')" />
                    </div>
                </div>
            </section>
        </dialog>
    </Teleport>
</template>

<style scoped>
.tour-dialog::backdrop { background: transparent; }
.tour-focus {
    pointer-events: none;
    box-shadow: 0 0 0 2px var(--color-brand-400), 0 0 0 150vmax rgb(8 7 15 / 62%);
}
.tour-card:not([style]) { inset: 50% auto auto 50%; transform: translate(-50%, -50%); }
.tour-card[style]::before {
    content: '';
    position: absolute;
    width: 14px;
    height: 14px;
    background: inherit;
    transform: translate(-50%, -50%) rotate(45deg);
}
[data-side="right"]::before { left: 0; top: var(--arrow); }
[data-side="left"]::before { left: 100%; top: var(--arrow); }
[data-side="bottom"]::before { left: var(--arrow); top: 0; }
[data-side="top"]::before { left: var(--arrow); top: 100%; }
@media (prefers-reduced-motion: no-preference) {
    .tour-focus { transition: top .2s, left .2s, width .2s, height .2s; }
    .tour-card { transition: top .2s, left .2s; }
}
</style>
