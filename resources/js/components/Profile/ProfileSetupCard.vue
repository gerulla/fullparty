<script setup lang="ts">
import { computed, ref } from 'vue'
import { Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { DashboardAccountCompletion } from '@/Types/Dashboard'

const props = defineProps<{ completion?: DashboardAccountCompletion }>()
const { t } = useI18n()
const expanded = ref(false)
const pending = computed(() => props.completion?.items.filter(item => !item.is_complete) ?? [])
const done = computed(() => props.completion?.items.filter(item => item.is_complete) ?? [])
const actions: Record<string, { href: () => string; icon: string; label: string }> = {
    email_verified: { href: () => route('verification.notice'), icon: 'i-lucide-mail-check', label: 'verify' },
    verified_character: { href: () => route('account.characters'), icon: 'i-lucide-user-round-plus', label: 'add' },
    primary_character: { href: () => route('account.characters'), icon: 'i-lucide-contact-round', label: 'choose' },
    platforms: { href: () => route('settings', { section: 'general' }) + '#platforms', icon: 'i-lucide-gamepad-2', label: 'choose' },
    joined_group: { href: () => route('groups.index'), icon: 'i-lucide-users-round', label: 'browse' },
    connected_discord: { href: () => route('settings', { section: 'discord' }), icon: 'i-lucide-gamepad-2', label: 'connect' },
    notification_preferences_reviewed: { href: () => route('settings', { section: 'notifications' }), icon: 'i-lucide-bell', label: 'review' },
}
const label = (key: string) => key === 'verified_character' ? t('profile.add_character') : t('dashboard.account_status.items.' + key + '.title')
</script>

<template>
    <section class="p-4 sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
            <div>
                <h2 class="text-xl font-bold tracking-tight text-highlighted">{{ completion && !pending.length ? t('dashboard.account_status.completed_tooltip') : t('profile.setup') }}</h2>
                <p v-if="pending.length" class="mt-0.5 text-sm text-muted">{{ t('dashboard.account_status.subtitle') }}</p>
            </div>
            <div v-if="completion" class="flex w-full items-center gap-3 sm:w-1/4 sm:min-w-32 sm:max-w-60 sm:flex-col-reverse sm:items-end sm:gap-1.5">
                <UProgress :model-value="completion.completed_count" :max="completion.total_count" :aria-label="t('profile.setup')" color="brand" size="md"
                    class="min-w-0 flex-1 sm:w-full sm:flex-none" :ui="{ base: 'rounded-full bg-elevation-3 dark:bg-elevation-6', indicator: 'rounded-full bg-brand-700 dark:bg-brand-400' }" />
                <span class="shrink-0 text-xs font-medium tabular-nums text-muted">{{ t('profile.of', { count: completion.completed_count, total: completion.total_count }) }}</span>
            </div>
        </div>
        <USkeleton v-if="!completion" class="mt-3 h-5 rounded" />
        <template v-else>
            <ul v-if="pending.length" class="mt-4 divide-y divide-muted overflow-hidden rounded-xl bg-elevation-1 ring-1 ring-black/8 dark:divide-white/8 dark:bg-elevation-4 dark:ring-white/8">
                <li v-for="item in pending" :key="item.key">
                    <Link :href="actions[item.key].href()" class="flex min-h-16 items-center gap-3 px-3 py-2.5 transition-colors hover:bg-brand-50 focus-visible:outline-inset sm:gap-4 sm:px-5 dark:hover:bg-elevation-5">
                        <UIcon :name="actions[item.key].icon" class="size-6 shrink-0 text-brand-700 dark:text-brand-300" />
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-highlighted sm:text-base">{{ label(item.key) }}</p>
                            <p class="mt-0.5 text-xs leading-snug text-muted sm:text-sm">{{ t('dashboard.account_status.items.' + item.key + '.description') }}</p>
                        </div>
                        <span class="hidden min-w-20 justify-center rounded-md px-3 py-1 text-sm font-semibold text-brand-700 ring-1 ring-brand-400/65 sm:inline-flex dark:text-brand-300">{{ t('profile.actions.' + actions[item.key].label) }}</span>
                        <UIcon name="i-lucide-chevron-right" class="size-4 shrink-0 text-brand-700 dark:text-brand-300" />
                    </Link>
                </li>
            </ul>
            <div v-if="done.length" class="mt-3 rounded-lg bg-brand-50 text-brand-800 ring-1 ring-brand-200/70 dark:bg-brand-400/10 dark:text-brand-200 dark:ring-brand-400/20">
                <button type="button" class="flex min-h-10 w-full items-center gap-3 rounded-lg px-4 text-start text-sm font-medium sm:px-5"
                    :aria-expanded="expanded" @click="expanded = !expanded">
                    <UIcon name="i-lucide-circle-check" class="size-5" />{{ t('profile.done', { count: done.length }) }}
                    <UIcon name="i-lucide-chevron-down" class="ms-auto motion-safe:transition-transform" :class="{ 'rotate-180': expanded }" />
                </button>
                <ul v-if="expanded" class="grid gap-x-4 gap-y-2 px-4 pt-1 pb-4 text-sm text-muted sm:grid-cols-2 sm:px-5">
                    <li v-for="item in done" :key="item.key" class="flex items-center gap-2"><UIcon name="i-lucide-check" class="size-4 shrink-0 text-success" />{{ label(item.key) }}</li>
                </ul>
            </div>
        </template>
    </section>
</template>
