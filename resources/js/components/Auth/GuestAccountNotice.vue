<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'

const page = usePage<{ guestAccount?: string | null; theme_preview_enabled?: boolean }>()
const { t } = useI18n()
const expanded = ref(false)
</script>

<template>
    <aside v-if="page.props.guestAccount && !page.component.startsWith('auth/')"
        :aria-label="t('general.guest_account.title')"
        class="fixed left-3 z-40 flex max-w-[calc(100vw-1.5rem)] flex-col items-start gap-2 font-inter print:hidden sm:left-5"
        :class="page.props.theme_preview_enabled ? 'bottom-11' : 'bottom-[max(1rem,env(safe-area-inset-bottom))]'">
        <div id="guest-account-details" class="w-80 max-w-full rounded-2xl bg-elevation-1 p-5 text-default shadow-xl ring-1 ring-default/40 dark:bg-elevation-4"
            :class="expanded ? 'block' : 'hidden xl:block'">
            <h2 class="flex items-center gap-2 text-base font-semibold text-highlighted">
                <UIcon name="i-lucide-user-round" class="size-5 shrink-0 text-brand-600 dark:text-brand-400" />
                {{ t('general.guest_account.title') }}
            </h2>
            <p class="mt-2 text-sm leading-relaxed text-toned">{{ t('general.guest_account.notice', { name: page.props.guestAccount }) }}</p>
            <Link :href="route('register')" class="mt-4 inline-flex min-h-10 items-center rounded-lg bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800 dark:bg-brand-400 dark:text-neutral-950 dark:hover:bg-brand-300">
                {{ t('general.guest_account.claim') }}
            </Link>
        </div>
        <button type="button" :aria-expanded="expanded" aria-controls="guest-account-details" @click="expanded = !expanded"
            class="flex min-h-11 items-center gap-2 rounded-full bg-elevation-1 px-4 text-sm font-medium text-highlighted shadow-lg ring-1 ring-default/60 dark:bg-elevation-4 xl:hidden">
            <UIcon name="i-lucide-user-round" class="size-4" />
            {{ t('general.guest_account.widget') }}
            <UIcon :name="expanded ? 'i-lucide-chevron-down' : 'i-lucide-chevron-up'" class="size-4" />
        </button>
    </aside>
</template>
