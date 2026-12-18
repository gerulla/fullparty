<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue'
import { useEventListener, usePreferredReducedMotion, useWindowSize } from '@vueuse/core'
import type { RadialMenuRequest } from '@/Types/Shared'

const props = defineProps<{ menu: RadialMenuRequest | null }>()
const emit = defineEmits<{ choose: [key: string]; cancel: []; dismiss: []; back: [] }>()
const layer = ref<HTMLElement>()
const id = useId()
const { width, height } = useWindowSize()
const reducedMotion = usePreferredReducedMotion()
const page = ref(0)
const active = ref(-1)
const picked = ref(-1)
const opening = ref(0)
let returnFocus: HTMLElement | null = null

const pageSize = 8
const pages = computed(() => Math.ceil((props.menu?.items.length ?? 0) / pageSize))
const items = computed(() => props.menu?.items.slice(page.value * pageSize, (page.value + 1) * pageSize) ?? [])
const highlighted = computed(() => items.value[active.value])
const failedImages = ref(new Set<string>())
const hasWideItems = computed(() => items.value.some(item => !item.image && !item.icon && (item.shortLabel ?? item.label).length > 3))
const xPadding = computed(() => hasWideItems.value ? 65 : 38)
const yPadding = computed(() => items.value.some(item => item.image || item.icon || item.caption || item.favorite) ? 54 : 38)
const radius = computed(() => {
    const ideal = hasWideItems.value && items.value.length > 4 ? 168 : items.value.length <= 2 ? 88 : 112
    return Math.max(1, Math.min(ideal, width.value / 2 - xPadding.value, height.value / 2 - yPadding.value))
})
const startAngle = computed(() => items.value.length === 2 ? Math.PI : -Math.PI / 2)

function fitCenter(point: number, extent: number, padding: number) {
    const inset = Math.min(extent / 2, radius.value + padding)
    return Math.max(inset, Math.min(point, extent - inset))
}

const cx = computed(() => fitCenter(props.menu?.x ?? 0, width.value, xPadding.value))
const cy = computed(() => fitCenter(props.menu?.y ?? 0, height.value, yPadding.value))
const buttons = computed(() => items.value.map((item, index) => {
    const angle = startAngle.value + index * 2 * Math.PI / items.value.length
    const left = cx.value + radius.value * Math.cos(angle)
    const top = cy.value + radius.value * Math.sin(angle)
    return {
        item,
        style: {
            left: left + 'px', top: top + 'px',
            '--travel-x': (props.menu!.x - left) + 'px', '--travel-y': (props.menu!.y - top) + 'px',
            '--item-color': item.color,
        },
    }
}))

// Keep the leaving layer long enough for the individual button transitions.
const duration = computed(() => reducedMotion.value === 'reduce' ? 0 : {
    enter: 190, leave: picked.value < 0 ? 165 : 485,
})

function sector(event: MouseEvent) {
    const x = event.clientX - cx.value
    const y = event.clientY - cy.value
    const distance = Math.hypot(x, y)
    if (distance < radius.value * .43 || distance > radius.value + 30) return -1
    const turn = (Math.atan2(y, x) - startAngle.value) / (Math.PI * 2)
    return Math.round((turn + 1) * items.value.length) % items.value.length
}

function pick(index: number) {
    if (!props.menu || picked.value >= 0) return
    const item = items.value[index]
    if (!item) { emit('cancel'); return }
    if (item.disabled || props.menu.loading) return
    active.value = picked.value = index
    emit('choose', item.key)
}

function changePage(delta: number) {
    if (pages.value <= 1) return
    page.value = (page.value + delta + pages.value) % pages.value
    active.value = -1
    layer.value?.focus({ preventScroll: true })
}

function keydown(event: KeyboardEvent) {
    if (!props.menu) return
    switch (event.key) {
        case 'Escape': case 'Tab': emit('cancel'); break
        case 'Backspace': if (props.menu.canGoBack) emit('back'); break
        case 'PageDown': changePage(1); break
        case 'PageUp': changePage(-1); break
        case 'ArrowRight': case 'ArrowDown':
            active.value = (active.value + 1) % items.value.length
            break
        case 'ArrowLeft': case 'ArrowUp':
            active.value = ((active.value < 0 ? 0 : active.value) + items.value.length - 1) % items.value.length
            break
        case 'Enter': case ' ':
            if (active.value >= 0) pick(active.value)
            break
        default: return
    }
    event.preventDefault()
    event.stopPropagation()
}

function beforeLeave(el: Element) {
    // Vue retains the last rendered DOM during leave. Mark the winner even when the
    // caller closes the menu in the same tick as the click or keyboard selection.
    el.querySelector(`[data-index="${picked.value}"]`)?.classList.add('radial-picked')
    el.setAttribute('aria-hidden', 'true')
    el.setAttribute('inert', '')
}

function restoreFocus() {
    if (returnFocus?.isConnected && (document.activeElement === document.body || layer.value?.contains(document.activeElement))) {
        returnFocus.focus({ preventScroll: true })
    }
    returnFocus = null
}

watch(() => props.menu, async menu => {
    if (!menu?.items.length) return
    if (typeof document !== 'undefined' && !returnFocus && document.activeElement instanceof HTMLElement) {
        returnFocus = document.activeElement
    }
    active.value = picked.value = -1
    page.value = 0
    opening.value++
    await nextTick()
    if (props.menu === menu) layer.value?.focus({ preventScroll: true })
}, { immediate: true })

function cancelIfOpen() { if (props.menu) emit('cancel') }
useEventListener('blur', () => { if (props.menu) emit('dismiss') })
useEventListener('resize', () => { if (props.menu) emit('dismiss') })
onBeforeUnmount(restoreFocus)
</script>

<template>
    <Teleport to="body">
        <Transition appear name="radial" :duration="duration" @before-leave="beforeLeave" @after-leave="!menu && restoreFocus()">
            <div v-if="menu?.items.length" :key="opening" ref="layer" role="menu" :aria-label="menu.label" tabindex="-1"
                :aria-busy="menu.loading || undefined"
                :aria-activedescendant="highlighted ? id + '-' + active : undefined"
                class="radial-menu fixed inset-0 z-[100] select-none outline-none"
                @mousemove.self="active = sector($event)" @click.self="pick(sector($event))" @contextmenu.prevent="cancelIfOpen" @keydown="keydown">
                <div class="radial-center" :style="{ left: cx + 'px', top: cy + 'px' }">
                    <span v-if="!highlighted" aria-hidden="true" class="radial-caption radial-stage">{{ menu.label }}</span>
                    <button type="button" tabindex="-1" class="radial-cancel" :class="{ 'opacity-0': highlighted }"
                        :aria-label="$t(menu.canGoBack ? 'general.back' : 'general.cancel')" @mousemove="active = -1" @click="menu.canGoBack ? emit('back') : cancelIfOpen()">
                        <UIcon :name="menu.loading ? 'i-lucide-loader-circle' : menu.canGoBack ? 'i-lucide-arrow-left' : 'i-lucide-x'"
                            class="size-4" :class="{ 'motion-safe:animate-spin': menu.loading }" />
                    </button>
                    <div v-if="highlighted" aria-hidden="true" class="radial-caption">
                        <strong v-if="highlighted.shortLabel">{{ highlighted.shortLabel }}</strong>
                        <span>{{ highlighted.label }}</span>
                    </div>
                    <div v-if="pages > 1" class="radial-pages">
                        <UButton tabindex="-1" icon="i-lucide-chevron-left" color="neutral" size="xs" variant="solid" :aria-label="$t('general.previous')" @click="changePage(-1)" />
                        <UButton tabindex="-1" icon="i-lucide-chevron-right" color="neutral" size="xs" variant="solid" :aria-label="$t('general.next')" @click="changePage(1)" />
                    </div>
                </div>
                <div v-for="({ item, style }, index) in buttons" :key="item.key" :data-index="index" class="radial-spoke" :style="style"
                    @mousemove.stop="active = index">
                    <button :id="id + '-' + index" type="button" role="menuitem" tabindex="-1"
                        :aria-label="item.shortLabel ? item.shortLabel + ' ' + item.label : item.label"
                        :aria-description="item.description || undefined" :disabled="item.disabled || menu.loading"
                        class="radial-button" :class="{ 'is-active': active === index && !item.disabled && !menu.loading, 'is-icon': item.image || item.icon, 'is-locked': item.disabled }"
                        @click="pick(index)">
                        <img v-if="item.image && !failedImages.has(item.image)" :src="item.image" alt="" draggable="false"
                            class="radial-image" @error="failedImages.add(item.image)">
                        <UIcon v-else-if="item.icon" :name="item.icon" class="size-full" />
                        <span v-else-if="item.shortLabel">{{ item.shortLabel }}</span>
                        <span v-else class="line-clamp-2 text-sm leading-tight">{{ item.label }}</span>
                        <span class="radial-check" aria-hidden="true"><UIcon name="i-lucide-check" class="size-3" /></span>
                    </button>
                    <span v-if="item.applicationMatch !== undefined" aria-hidden="true"
                        class="radial-match" :class="item.applicationMatch ? 'bg-green-700' : 'bg-red-700'">
                        <UIcon :name="item.applicationMatch ? 'i-lucide-check' : 'i-lucide-x'" class="size-3.5" />
                    </span>
                    <span v-if="item.caption || item.favorite" aria-hidden="true" class="radial-detail" @click="pick(index)">
                        <svg v-if="item.favorite" viewBox="0 0 24 24" fill="currentColor" class="radial-heart">
                            <path d="M12 21.3 10.55 20C5.4 15.36 2 12.28 2 8.5a5.5 5.5 0 0 1 10-3.16A5.5 5.5 0 0 1 22 8.5c0 3.78-3.4 6.86-8.55 11.51z" />
                        </svg>
                        {{ item.caption }}
                    </span>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.radial-menu {
    --radial-surface: var(--ui-bg-elevated);
    --radial-shadow: 0 1px 5px #0008, 0 5px 12px #0006, 0 10px 24px #0005;
    --radial-active-shadow: 0 2px 8px #0009, 0 8px 18px #0007, 0 12px 30px #0006;
    --radial-detail-shadow: 0 2px 4px #0007, 0 4px 10px #0005;
}
:where(.light) .radial-menu {
    --radial-surface: white;
    --radial-role-weight: 64%;
    --radial-shadow: 0 2px 5px #1e293b30, 0 6px 16px #1e293b25;
    --radial-active-shadow: 0 3px 7px #1e293b38, 0 8px 20px #1e293b30;
    --radial-detail-shadow: 0 1px 3px #1e293b30, 0 3px 9px #1e293b20;
}
.radial-spoke, .radial-center {
    position: absolute;
    translate: -50% -50%;
}
.radial-spoke {
    --accent: color-mix(in oklab, var(--item-color, var(--ui-border-accented)) var(--radial-role-weight, 83%), var(--ui-text-highlighted));
    width: max-content;
    min-width: 3rem;
    max-width: 7rem;
    height: 3rem;
}
.radial-button {
    position: relative;
    display: grid;
    width: 100%;
    height: 100%;
    place-items: center;
    padding: .3rem .5rem;
    border: 2px solid var(--accent);
    border-radius: .75rem;
    background: color-mix(in oklab, var(--accent) 11%, var(--radial-surface));
    box-shadow: var(--radial-shadow);
    color: var(--ui-text-highlighted);
    font-size: 1.1rem;
    font-weight: 750;
    line-height: 1;
    cursor: pointer;
    transition: scale 100ms ease-out, background-color 100ms, box-shadow 100ms;
}
.radial-button.is-active, .radial-picked .radial-button {
    scale: 1.08;
    outline: 2px solid var(--accent);
    outline-offset: 3px;
    box-shadow: var(--radial-active-shadow);
    background: color-mix(in oklab, var(--accent) 24%, var(--radial-surface));
}
.radial-button:active { scale: .94; }
.radial-button.is-icon { width: 3rem; padding: 0; }
.radial-image { width: 100%; height: 100%; object-fit: contain; border-radius: inherit; }
.radial-button.is-locked { filter: grayscale(1); opacity: .68; cursor: not-allowed; scale: 1; }
.radial-detail {
    position: absolute;
    top: calc(100% + .3rem);
    left: 50%;
    translate: -50% 0;
    display: flex;
    align-items: center;
    gap: .22rem;
    font-size: .8125rem;
    font-weight: 750;
    line-height: 1;
    font-variant-numeric: tabular-nums;
    padding: .125rem .375rem;
    color: var(--ui-text-highlighted);
    background: var(--radial-surface);
    border-radius: .375rem;
    box-shadow: var(--radial-detail-shadow);
}
.radial-match {
    position: absolute;
    right: -.25rem;
    bottom: -.25rem;
    display: grid;
    place-items: center;
    width: 1.125rem;
    height: 1.125rem;
    border: 1.5px solid var(--ui-bg);
    border-radius: 50%;
    color: white;
    box-shadow: 0 1px 3px #0008;
    pointer-events: none;
}
.radial-heart { width: .875rem; height: .875rem; color: var(--color-red-500); filter: drop-shadow(0 1px 2px #0007); }
:where(.light) .radial-heart { color: var(--color-rose-700); filter: none; }
.radial-check {
    position: absolute;
    top: -5px;
    right: -5px;
    display: grid;
    width: 1.1rem;
    height: 1.1rem;
    place-items: center;
    border: 1.5px solid var(--ui-bg);
    border-radius: 50%;
    background: var(--accent);
    color: var(--ui-bg);
    opacity: 0;
}
.is-active .radial-check, .radial-picked .radial-check { opacity: 1; }
.radial-cancel {
    display: grid;
    width: 1.75rem;
    height: 1.75rem;
    place-items: center;
    border-radius: 50%;
    background: var(--radial-surface);
    color: var(--ui-text-muted);
    box-shadow: 0 2px 8px #0003;
    cursor: pointer;
}
.radial-cancel:hover { color: var(--ui-text-highlighted); }
.radial-caption, .radial-pages {
    position: absolute;
    left: 50%;
    translate: -50% -50%;
}
.radial-caption {
    pointer-events: none;
    top: 50%;
    width: max-content;
    max-width: 7rem;
    padding: .35rem .65rem;
    border-radius: .65rem;
    background: var(--radial-surface);
    box-shadow: 0 2px 10px #0003;
    color: var(--ui-text-highlighted);
    font-size: .75rem;
    font-weight: 550;
    line-height: 1.2;
    text-align: center;
    overflow-wrap: anywhere;
}
.radial-caption strong { display: block; margin-bottom: .15rem; font-size: 1.15rem; }
.radial-stage { top: -.35rem; translate: -50% -100%; }
.radial-pages { top: calc(100% + 1.25rem); display: flex; gap: .3rem; }
:where(.light) .radial-pages :deep(button) {
    background-color: var(--radial-surface);
    color: var(--ui-text-toned);
    box-shadow: var(--radial-detail-shadow);
}
:where(.light) .radial-pages :deep(button:hover) { background-color: var(--color-brand-100); }

.radial-enter-active .radial-spoke { transition: transform 190ms cubic-bezier(.16, 1, .3, 1), opacity 135ms ease-out; }
.radial-leave-active .radial-spoke { transition: transform 165ms cubic-bezier(.42, 0, .7, .35), opacity 165ms ease-in; }
.radial-enter-from .radial-spoke, .radial-leave-to .radial-spoke {
    transform: translate(var(--travel-x), var(--travel-y)) scale(.35);
    opacity: 0;
}
.radial-leave-active .radial-picked { transition: transform 120ms ease-in 365ms, opacity 120ms ease-in 365ms; }
.radial-leave-to .radial-picked { transform: scale(0); }
.radial-enter-active .radial-center, .radial-leave-active .radial-center { transition: opacity 115ms ease; }
.radial-enter-from .radial-center, .radial-leave-to .radial-center { opacity: 0; }
.radial-leave-active { pointer-events: none; }
@media (prefers-reduced-motion: reduce) {
    .radial-spoke, .radial-center, .radial-button { transition: none !important; }
    .radial-spoke { transform: none !important; }
}
</style>
