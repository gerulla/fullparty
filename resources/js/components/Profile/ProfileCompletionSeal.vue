<script setup lang="ts">
import { Badge as BadgeOutline } from 'lucide-vue-next'
import { useI18n } from 'vue-i18n'

withDefaults(defineProps<{ phase?: 'card' | 'forming' | 'pouring' | 'sealed' }>(), { phase: 'sealed' })
const { t } = useI18n()
</script>

<template>
    <span class="setup-seal pointer-events-none absolute inset-0 rounded-full" :data-phase="phase"
        :role="phase === 'sealed' ? 'img' : undefined" :aria-hidden="phase !== 'sealed'"
        :aria-label="phase === 'sealed' ? t('dashboard.account_status.completed_tooltip') : undefined">
        <svg aria-hidden="true" viewBox="0 0 100 100" class="absolute -inset-1 size-[calc(100%+0.5rem)] overflow-visible fill-none stroke-current">
            <g transform="rotate(45 50 50)">
                <path d="M50 2a48 48 0 0 1 0 96" pathLength="1" />
                <path d="M50 2a48 48 0 0 0 0 96" pathLength="1" />
            </g>
        </svg>
        <span class="setup-check absolute top-[85.355%] left-[85.355%] grid size-6 -translate-x-1/2 -translate-y-1/2 place-items-center sm:size-8">
            <BadgeOutline aria-hidden="true" viewBox="1 1 22 22" :stroke-width="1.7"
                class="absolute inset-0 size-full fill-[var(--ui-bg-elevation-1)] dark:fill-[var(--ui-bg-elevation-3)]" />
            <UIcon name="i-lucide-check" class="relative size-4 sm:size-5" />
        </span>
    </span>
</template>

<style scoped>
.setup-seal { color: var(--color-brand-600); }
.dark .setup-seal { color: var(--color-brand-400); }
.setup-seal > svg { opacity: 0; }
.setup-seal:is([data-phase="pouring"], [data-phase="sealed"]) > svg { opacity: 1; }
.setup-seal > svg path {
    stroke-width: 1.5;
    stroke-dasharray: 1;
    stroke-dashoffset: 1;
}
.setup-seal:is([data-phase="pouring"], [data-phase="sealed"]) > svg path { stroke-dashoffset: 0; }
.setup-seal[data-phase="pouring"] > svg path { transition: stroke-dashoffset 620ms cubic-bezier(.32,0,.14,1); }
.setup-seal[data-phase="sealed"] > svg path { stroke-dasharray: none; }
.setup-check { opacity: 0; transform: scale(.36) rotate(-18deg); }
.setup-seal[data-phase="sealed"] .setup-check {
    opacity: 1;
    transform: none;
    transition: opacity 180ms ease-out, transform 390ms cubic-bezier(.2,1.5,.35,1);
}
@media (prefers-reduced-motion: reduce) {
    .setup-seal > svg path, .setup-seal .setup-check { transition: none !important; }
}
</style>
