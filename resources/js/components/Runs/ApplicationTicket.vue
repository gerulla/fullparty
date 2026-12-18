<script setup lang="ts">
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import { useI18n } from 'vue-i18n'
import type { AccountApplication } from '@/Types/ActivityCore'
import { localizedValue } from '@/utils/localizedValue'
import { getRunParticipationMeta } from '@/utils/runParticipationMeta'
import { useDateTimeFormat } from '@/composables/useDateTimeFormat'

const props = defineProps<{ application: AccountApplication }>()
defineEmits<{ actions: [] }>()
const { t, locale } = useI18n()
const { formatDateTime, formatTimeWithMode } = useDateTimeFormat()
const title = computed(() => props.application.activity.title || localizedValue(props.application.activity.type_name, locale.value) || t('groups.activities.cards.unknown_type'))
const character = computed(() => props.application.character.name || t('applications.unknown_character'))
const date = computed(() => props.application.activity.starts_at)
const status = computed(() => getRunParticipationMeta(props.application.participation_status))
const placement = computed(() => {
    const slot = props.application.assignment
    if (!slot || !props.application.is_rostered) return ''
    return [localizedValue(slot.group_label, locale.value) || slot.group_key, slot.character_class?.name].filter(Boolean).join(' · ')
})
const href = computed(() => {
    const { activity, group, id } = props.application
    if (!activity.id || !group.slug) return null
    return route('groups.activities.overview', {
        group: group.slug, activity: activity.id,
        ...(activity.needs_application ? { view: 'application', application_id: id } : {}),
    }, false)
})
const linkLabel = computed(() => [
    t(props.application.activity.needs_application ? 'groups.activities.overview.participation.view_application' : 'applications.view_run'),
    title.value,
    t('runs.participation.statuses.' + props.application.participation_status),
    placement.value,
].filter(Boolean).join(' · '))
const stubTone = {
    brand: 'bg-brand-100 text-brand-800 dark:bg-brand-400/12 dark:text-brand-300',
    warning: 'bg-amber-100 text-amber-900 dark:bg-amber-400/10 dark:text-amber-300',
    info: 'bg-sky-100 text-sky-900 dark:bg-sky-400/10 dark:text-sky-300',
    error: 'bg-red-100 text-red-800 dark:bg-red-400/10 dark:text-red-300',
    success: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300',
    neutral: 'bg-elevation-3 text-toned dark:bg-elevation-5',
}
</script>

<template>
    <article class="@container [--ticket-page:var(--ui-bg-elevation-2)] dark:[--ticket-page:var(--ui-bg-elevation-1)] [--ticket-paper:var(--ui-bg-elevation-1)] dark:[--ticket-paper:var(--ui-bg-elevation-3)]">
        <div class="ticket relative isolate grid rounded-xl drop-shadow-sm hover:drop-shadow-md">
            <div class="body min-w-0 gap-x-3 gap-y-1.5 px-4 py-3">
                <img v-if="application.character.avatar_url" :src="application.character.avatar_url" alt="" loading="lazy" decoding="async" class="portrait size-10 rounded-full object-cover">
                <span v-else class="portrait grid size-10 place-items-center rounded-full bg-elevation-4"><UIcon name="i-lucide-user-round" /></span>
                <div class="identity min-w-0">
                    <h2 class="font-semibold leading-snug text-highlighted [overflow-wrap:anywhere]">
                        {{ title }}
                    </h2>
                    <p class="mt-0.5 text-sm text-toned [overflow-wrap:anywhere]">{{ application.group.name || t('applications.unknown_group') }}</p>
                </div>
                <div class="metadata flex min-w-0 flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted">
                    <span class="inline-flex items-center gap-1.5">
                        <UIcon name="i-lucide-calendar-days" class="size-4 shrink-0" />
                        <time v-if="date" :datetime="date" :title="formatDateTime(date)">{{ formatDateTime(date, { day: 'numeric', month: 'short' }) }} · {{ formatTimeWithMode(date) }}</time>
                        <template v-else>{{ t('groups.activities.cards.no_time') }}</template>
                    </span>
                    <span class="inline-flex min-w-0 items-center gap-1.5">
                        <img v-if="application.character.avatar_url" :src="application.character.avatar_url" alt="" loading="lazy" class="mini-portrait size-5 shrink-0 rounded-full object-cover">
                        <UIcon name="i-lucide-user-round" class="size-4 shrink-0" :class="{ 'wide-icon': application.character.avatar_url }" />
                        <span class="[overflow-wrap:anywhere]">{{ character }}</span>
                    </span>
                </div>
                <UButton class="actions relative z-10 self-start rounded-full" color="neutral" variant="ghost" size="sm"
                    icon="i-lucide-ellipsis" :aria-label="t('general.actions') + ' · ' + title" @click="$emit('actions')" />
            </div>
            <component :is="href ? Link : 'div'" :href="href ?? undefined" class="grid min-w-0 outline-none" :class="{ 'ticket-link': href }"
                :aria-label="href ? linkLabel : undefined">
                <div class="stub-paper grid min-w-0">
                    <div class="stub relative flex min-w-0 items-center gap-2 px-4 py-3.5 @min-[38rem]:py-2.5" :class="stubTone[status?.color ?? 'neutral']">
                        <span v-if="href" aria-hidden="true" class="stub-tear" />
                        <UIcon :name="status?.icon || 'i-lucide-file-text'" class="size-5 shrink-0" />
                        <div class="stub-text flex min-w-0 flex-1 flex-wrap items-baseline justify-between gap-x-2">
                            <strong class="text-sm">{{ t('runs.participation.statuses.' + application.participation_status) }}</strong>
                            <span v-if="placement" class="text-xs text-toned [overflow-wrap:anywhere]">{{ placement }}</span>
                        </div>
                        <UIcon v-if="href" name="i-lucide-chevron-right" class="size-4 shrink-0" />
                    </div>
                </div>
            </component>
        </div>
    </article>
</template>

<style scoped>
.body { position: relative; display: grid; grid-template-columns: minmax(0, 1fr) auto; grid-template-areas: "identity actions" "metadata metadata"; align-items: center; }
.identity { grid-area: identity; }
.portrait { display: none; grid-area: portrait; }
.metadata { grid-area: metadata; }
.actions { grid-area: actions; }
.wide-icon { display: none; }
.ticket-link::after { content: ""; position: absolute; inset: 0; z-index: 1; border-radius: .75rem; }
.ticket:has(.ticket-link:focus-visible) { outline: 2px solid var(--ui-primary); outline-offset: 2px; }
.body::before {
    content: ""; position: absolute; inset: 0; z-index: -1; border-radius: .75rem .75rem 0 0;
    --notch-start: bottom left; --notch-end: bottom right;
}
.stub-paper { --notch-start: top left; --notch-end: top right; border-radius: 0 0 .75rem .75rem; }
.body::before, .stub-paper {
    background: var(--ticket-paper);
    mask-image: radial-gradient(circle at var(--notch-start), transparent .29rem, black .34rem),
        radial-gradient(circle at var(--notch-end), transparent .29rem, black .34rem);
    mask-composite: intersect;
}
.stub { border-radius: inherit; border-top: 1px dashed color-mix(in srgb, currentColor 40%, transparent); }
.stub-tear { display: none; }
@media (hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference) {
    .stub-paper {
        transform-origin: top left;
        --peel: perspective(700px) rotate(atan2(7px, 100cqi)) rotateX(-8deg);
        transition: transform 220ms cubic-bezier(.2,.75,.25,1);
    }
    .ticket:hover .ticket-link .stub-paper { transform: var(--peel); }
    .stub-tear {
        --tear-edge: polygon(0 0, 100% 0, 100% 100%, 86% 68%, 79% 80%, 66% 47%, 58% 58%, 43% 30%, 35% 40%, 21% 17%, 14% 23%);
        --tear-gap: scaleY(.7);
        display: block;
        position: absolute;
        top: -1px;
        right: 0;
        width: min(30%, 6rem);
        height: .65rem;
        transform: scale(0);
        transform-origin: top right;
        transition: transform 180ms ease-out;
    }
    .ticket:hover .stub-tear { transform: scale(1); }
    /* The page shows through the opening. A thin lip of folded paper catches the light. */
    .stub-tear::before, .stub-tear::after {
        content: "";
        position: absolute;
        inset: 0;
        clip-path: var(--tear-edge);
        transform-origin: inherit;
    }
    .stub-tear::before { background: color-mix(in srgb, currentColor 30%, transparent); }
    .stub-tear::after { background: var(--ticket-page); transform: var(--tear-gap); }
    @container (min-width: 38rem) {
        .stub-paper { transform-origin: bottom left; --peel: perspective(700px) rotate(2deg) rotateY(8deg); }
        .stub-tear {
            --tear-edge: polygon(0 0, 100% 0, 67% 15%, 80% 22%, 49% 35%, 60% 43%, 29% 58%, 40% 65%, 15% 80%, 24% 86%, 0 100%);
            --tear-gap: scaleX(.7);
            inset: 0 auto auto -1px;
            width: .65rem;
            height: min(58%, 3.25rem);
            transform-origin: top left;
        }
    }
}
@container (min-width: 38rem) {
    .ticket { grid-template-columns: minmax(0, 1fr) clamp(11rem, 22%, 15rem); }
    .body { grid-template-columns: auto minmax(0, 1fr) auto; grid-template-areas: "portrait identity actions" "portrait metadata actions"; }
    .portrait { display: grid; }
    .wide-icon { display: block; }
    .mini-portrait { display: none; }
    .body::before { --notch-start: top right; --notch-end: bottom right; border-radius: .75rem 0 0 .75rem; }
    .stub-paper { --notch-start: top left; --notch-end: bottom left; border-radius: 0 .75rem .75rem 0; }
    .stub { border-top: 0; border-left: 1px dashed color-mix(in srgb, currentColor 40%, transparent); }
    .stub-text { flex-direction: column; }
}
@container (min-width: 56rem) {
    .body { grid-template-columns: auto minmax(0, 1fr) minmax(11rem, 30%) auto; grid-template-areas: "portrait identity metadata actions"; }
    .metadata { flex-direction: column; align-items: flex-start; }
    .actions { align-self: center; }
    @media (min-width: 96rem) {
        .body { padding: 1.25rem; column-gap: 1rem; }
        .portrait { width: 2.75rem; height: 2.75rem; }
        .stub { padding-inline: 1.25rem; }
    }
}
</style>
