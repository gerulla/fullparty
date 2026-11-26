<script setup lang="ts">
import { computed, ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import { useToast } from '@nuxt/ui/composables'
import V2Layout from '@/Layouts/V2Layout.vue'
import ApplicationTicket from '@/components/Runs/ApplicationTicket.vue'
import AddToCalendarMenu from '@/components/Groups/Activities/AddToCalendarMenu.vue'
import PartyFinderInfoPanel from '@/components/Groups/Activities/PartyFinderInfoPanel.vue'
import { useAccountApplicationFeed } from '@/composables/useAccountApplicationFeed'
import { localizedValue } from '@/utils/localizedValue'
import type { AccountApplication, AccountApplicationPage } from '@/Types/ActivityCore'

defineOptions({ layout: V2Layout })
const props = defineProps<{ applications: AccountApplicationPage }>()
const { t, locale } = useI18n()
const toast = useToast()
const { rows, search, loading, failed, markerIndex, showLoadButton, hasMore, setMarker, loadMore } = useAccountApplicationFeed(() => props.applications)
const selected = ref<AccountApplication | null>(null)
const confirming = ref(false)
const withdrawing = ref(false)
const title = computed(() => selected.value?.activity.title || localizedValue(selected.value?.activity.type_name, locale.value) || t('groups.activities.cards.unknown_type'))
const progress = computed(() => localizedValue(selected.value?.activity.target_prog_point_label, locale.value) || selected.value?.activity.target_prog_point_key)
const runParams = computed(() => selected.value?.group.slug && selected.value.activity.id
    ? { group: selected.value.group.slug, activity: selected.value.activity.id } : null)
const withdrawLabel = computed(() => t(selected.value?.is_rostered ? 'applications.withdraw.action_run' : 'applications.withdraw.action_application'))

function closeActions() {
    if (withdrawing.value) return
    selected.value = null
    confirming.value = false
}

function withdraw() {
    if (!selected.value || withdrawing.value) return
    withdrawing.value = true
    router.delete(route('account.applications.destroy', selected.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            selected.value = null
            confirming.value = false
            toast.add({ title: t('applications.withdraw.success_title'), color: 'success' })
        },
        onError: () => toast.add({ title: t('applications.withdraw.error_title'), color: 'error' }),
        onFinish: () => { withdrawing.value = false },
    })
}
</script>

<template>
    <div class="mx-auto w-full min-w-0 space-y-5 2xl:max-w-6xl">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold tracking-tight text-highlighted sm:text-3xl">{{ t('applications.title') }}</h1>
            <UInput v-model="search" icon="i-lucide-search" :maxlength="200" class="w-full sm:w-80"
                :aria-label="t('applications.search')" :placeholder="t('applications.search')" />
        </header>

        <ul v-if="rows.length" class="space-y-2 sm:space-y-2.5" :aria-busy="loading">
            <li v-for="(application, index) in rows" :key="application.id" class="relative">
                <ApplicationTicket :application="application" @actions="selected = application" />
                <span v-if="index === markerIndex" :ref="el => setMarker(el as Element | null)"
                    aria-hidden="true" class="pointer-events-none absolute inset-x-0 bottom-0 h-px" />
            </li>
        </ul>
        <UAlert v-else-if="!loading && !failed" color="neutral" variant="soft" class="rounded-xl"
            :icon="search.trim() ? 'i-lucide-search-x' : 'i-lucide-inbox'"
            :title="t(search.trim() ? 'applications.search_empty_title' : 'applications.empty_title')"
            :description="t(search.trim() ? 'applications.search_empty_description' : 'applications.empty_description')" />

        <div v-if="hasMore || loading || failed" class="flex flex-col items-center gap-2 py-2" aria-live="polite">
            <p v-if="failed" role="alert" class="text-sm text-error">{{ t('applications.load_error') }}</p>
            <UButton v-if="showLoadButton || (hasMore && !loading)" type="button" color="neutral" variant="subtle"
                class="rounded-full" :class="{ 'sr-only focus:not-sr-only': !showLoadButton }"
                :loading="loading" :label="t(failed ? 'runs.search.retry' : 'applications.load_more')" @click="loadMore" />
            <span v-if="loading && !showLoadButton" role="status" class="inline-flex items-center gap-2 text-sm text-muted">
                <UIcon name="i-lucide-loader-circle" class="size-4 motion-safe:animate-spin" />{{ t('general.loading') }}
            </span>
        </div>

        <UModal :open="!!selected" :title="confirming ? t('applications.withdraw.confirm_title') : title"
            :description="confirming ? t(selected?.is_rostered ? 'applications.withdraw.confirm_description_run' : 'applications.withdraw.confirm_description_application') : selected?.group.name || undefined"
            :dismissible="!withdrawing" @update:open="open => { if (!open) closeActions() }">
            <template #body>
                <div v-if="selected && !confirming" class="space-y-4">
                    <div v-if="selected.review_reason"><h3 class="text-sm font-medium">{{ t('applications.review_reason') }}</h3><p class="whitespace-pre-wrap break-words">{{ selected.review_reason }}</p></div>
                    <div v-if="selected.notes"><h3 class="text-sm font-medium">{{ t('applications.notes') }}</h3><p class="whitespace-pre-wrap break-words">{{ selected.notes }}</p></div>
                    <PartyFinderInfoPanel v-if="selected.activity.party_finder_info" :info="selected.activity.party_finder_info" />
                    <div class="flex flex-wrap gap-2">
                        <Link v-if="runParams" :href="route('groups.activities.overview', runParams, false)" class="inline-flex items-center gap-1.5 rounded-md px-3 py-2 text-sm font-medium hover:bg-elevation-3"><UIcon name="i-lucide-arrow-up-right" />{{ t('applications.view_run') }}</Link>
                        <AddToCalendarMenu v-if="runParams" :title="title" :group-name="selected.group.name || t('applications.unknown_group')"
                            :starts-at="selected.activity.starts_at" :duration-hours="selected.activity.duration_hours" :status="selected.activity.status"
                            :overview-url="route('groups.activities.overview', runParams)" :ics-url="route('groups.activities.calendar', runParams)"
                            :enabled="selected.group.calendar_sync_enabled" :notes="selected.notes" :progress-point="progress" />
                        <UButton v-if="selected.can_withdraw" :label="withdrawLabel" icon="i-lucide-log-out" color="error" variant="ghost" @click="confirming = true" />
                    </div>
                </div>
                <UAlert v-else color="warning" variant="soft" icon="i-lucide-triangle-alert"
                    :title="t('applications.withdraw.warning_title')" :description="t('applications.withdraw.warning_description')" />
            </template>
            <template v-if="confirming" #footer>
                <div class="flex w-full justify-end gap-2">
                    <UButton color="neutral" variant="ghost" :label="t('general.cancel')" :disabled="withdrawing" @click="confirming = false" />
                    <UButton color="error" :label="withdrawLabel" :loading="withdrawing" @click="withdraw" />
                </div>
            </template>
        </UModal>
    </div>
</template>
