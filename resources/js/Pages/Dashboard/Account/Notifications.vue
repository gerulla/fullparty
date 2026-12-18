<script setup lang="ts">
import type { NotificationHistoryFilters, NotificationPageData, NotificationRecord } from "@/Types/Notifications"
import { computed, onMounted, ref, shallowRef } from 'vue'
import { useElementSize } from '@vueuse/core'
import { Link, router } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import { useI18n } from 'vue-i18n'
import { useToast } from '@nuxt/ui/composables'
import V2Layout from '@/Layouts/V2Layout.vue'
import PageHeader from '@/components/PageHeader.vue'
import ReminderJoiningDetails from '@/components/Notifications/ReminderJoiningDetails.vue'
import { useNotificationHistory } from '@/composables/useNotificationHistory'
import { createDateTimeFormatter } from "@/utils/dateTimeFormat";
import {
	formatNotificationTime,
	resolveNotificationDescription,
	resolveNotificationMeta,
	resolveNotificationTitle,
} from '@/utils/notificationPresentation'

defineOptions({ layout: V2Layout })

const props = defineProps<{
	notificationsPage: NotificationPageData
	unreadCount: number
	filters: NotificationHistoryFilters
	categories: string[]
}>()

const { t, locale } = useI18n()
const toast = useToast()

const { search, status, category, items: notifications, pagination, filtered, loading, appending, failed, fetchPage, reset, markedRead, markedAllRead } =
	useNotificationHistory(props.notificationsPage, props.filters)
const statuses = ['all', 'unread', 'read'] as const
const categoryOptions = computed(() => [
	{ value: 'all', label: t('notifications.page.all_categories') },
	...props.categories.map(value => ({ value, label: t('settings.notifications.' + value) })),
])
const isMarkingAllRead = ref(false)
const markingId = ref<string | null>(null)
const markingRead = computed(() => isMarkingAllRead.value || markingId.value !== null)
const topbar = shallowRef<HTMLElement | null>(null)
const { height: topbarHeight } = useElementSize(topbar, { width: 0, height: 64 }, { box: 'border-box' })
onMounted(() => { topbar.value = document.querySelector('[data-run-search-header]') })

const openNotificationCard = (event: MouseEvent, url: string) => {
	if (!(event.target instanceof Element) || event.target.closest('a, button') || window.getSelection()?.toString()) return
	router.visit(url)
}

const formatExactDateTime = (value: string | null) => {
	if (!value) {
		return t('notifications.ui.just_now')
	}

	return createDateTimeFormatter(locale.value, {
		year: 'numeric',
		month: '2-digit',
		day: '2-digit',
		hour: '2-digit',
		minute: '2-digit',
	}).format(new Date(value))
}

const markAsRead = (notification: NotificationRecord) => {
	if (!notification.is_unread || markingRead.value || loading.value) return
	markingId.value = notification.id
	router.post(notification.read_url, {}, {
		only: ['notificationsPage', 'notifications', 'unreadCount'],
		preserveState: true,
		preserveScroll: true,
		onSuccess: page => markedRead(notification.id, page.props.notificationsPage as NotificationPageData),
		onFinish: () => { markingId.value = null },
	})
}

const markAllAsRead = () => {
	if (markingRead.value || loading.value || props.unreadCount === 0) {
		return
	}

	isMarkingAllRead.value = true

	router.post(route('account.notifications.read-all'), {}, {
		preserveState: true,
		preserveScroll: true,
		onSuccess: (page) => {
			markedAllRead(page.props.notificationsPage as NotificationPageData, Number(page.props.unreadCount))

			toast.add({
				title: t('notifications.page.mark_all_success_title'),
				description: t('notifications.page.mark_all_success_description'),
				color: 'success',
			})
		},
		onFinish: () => {
			isMarkingAllRead.value = false
		},
	})
}
</script>

<template>
	<div class="mx-auto w-full xl:max-w-5xl">
		<PageHeader
			:title="t('notifications.page.title')"
			:subtitle="t('notifications.page.subtitle')"
		/>

		<div class="mt-2 space-y-4">
			<div class="flex flex-wrap items-center gap-2">
				<UInput v-model="search" type="search" icon="i-lucide-search" :maxlength="120" size="lg"
					class="w-full min-w-0 md:w-auto md:flex-1" :disabled="markingRead"
					:aria-label="t('notifications.page.search')" :placeholder="t('notifications.page.search')" />
				<USelect v-model="category" :items="categoryOptions" icon="i-lucide-list-filter" size="lg"
					class="min-w-0 grow sm:grow-0 md:max-w-60" :disabled="markingRead" :aria-label="t('notifications.page.category')" />
				<div role="group" :aria-label="t('notifications.page.read_status')"
					class="flex items-center gap-0.5 rounded-lg bg-elevation-2 p-1 dark:bg-elevation-3">
					<UButton v-for="option in statuses" :key="option" color="neutral" size="sm"
						:variant="status === option ? 'outline' : 'ghost'" :aria-pressed="status === option"
						:disabled="markingRead" :label="t('notifications.page.' + option, 2)" @click="status = option" />
				</div>
				<UButton v-if="filtered" size="sm" color="neutral" variant="ghost" icon="i-lucide-filter-x"
					:aria-label="t('notifications.page.clear_filters')" :title="t('notifications.page.clear_filters')" :disabled="markingRead" @click="reset" />
			</div>

			<div class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 rounded-xl bg-elevation-1 px-4 py-2.5 shadow-sm ring-1 ring-default dark:bg-elevation-3"
				:class="{ 'sticky z-20': unreadCount > 0 }"
				:style="{ top: `calc(${topbarHeight}px + .5rem)` }">
				<div>
					<p class="text-sm font-semibold text-highlighted">
						{{ t('notifications.page.unread_count', { count: unreadCount }) }}
					</p>
					<p v-if="!failed || appending" aria-live="polite" class="text-xs text-muted">
						{{ loading && !appending ? t('general.loading') : t(filtered ? 'notifications.page.matches' : 'notifications.page.total_count', { count: pagination.total }) }}
					</p>
				</div>
				<UButton
					v-if="unreadCount > 0"
					color="neutral"
					variant="outline"
					icon="i-lucide-check-check"
					:loading="isMarkingAllRead"
					:disabled="loading || markingId !== null"
					:label="t('notifications.ui.mark_all_as_read')"
					@click="markAllAsRead"
				/>
			</div>

			<div v-if="failed && !appending" role="alert" class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-elevated p-4">
				<p class="text-sm">{{ t('notifications.page.load_error') }}</p>
				<UButton :label="t('general.try_again')" color="neutral" variant="outline" @click="fetchPage()" />
			</div>
			<div v-else-if="loading && !appending" aria-hidden="true" class="space-y-3">
				<USkeleton v-for="i in 3" :key="i" class="h-24 rounded-xl" />
			</div>
			<div v-else-if="!notifications.length" class="space-y-3 rounded-xl bg-elevation-1 p-6 text-center dark:bg-elevation-2">
				<UIcon :name="filtered ? 'i-lucide-search' : 'i-lucide-bell'" class="size-6 text-muted" />
				<h2 class="font-semibold text-highlighted">{{ t(filtered ? 'notifications.page.no_matches' : 'notifications.page.empty_title') }}</h2>
				<p v-if="!filtered" class="text-sm text-muted">{{ t('notifications.page.empty_description') }}</p>
				<UButton v-else color="neutral" variant="outline" :label="t('notifications.page.clear_filters')" :disabled="markingRead" @click="reset" />
			</div>
			<div v-else class="space-y-4">
				<UCard
					v-for="notification in notifications"
					:key="notification.id"
					class="cursor-pointer border ring-0 transition-[scale,border-color] duration-150 xl:motion-safe:hover:scale-101 motion-reduce:transition-none dark:bg-elevated/25"
					:class="notification.is_unread ? 'border-brand-500 dark:border-brand-400' : 'border-default hover:border-accented'"
					@click.left.exact="openNotificationCard($event, notification.open_url)"
				>
					<div class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-2 sm:gap-4">
						<div class="mt-0.5 grid size-9 place-items-center rounded-md border border-default bg-default sm:size-11">
							<UIcon :name="resolveNotificationMeta(notification).icon" :class="[resolveNotificationMeta(notification).iconColor, 'size-5']" />
						</div>
						<div class="min-w-0">
							<div class="mb-1.5 flex flex-wrap items-center gap-2">
								<UBadge
									color="neutral"
									:variant="notification.is_unread ? 'soft' : 'subtle'"
									:class="{ 'bg-brand-100 text-brand-800 dark:bg-brand-400/15 dark:text-brand-200': notification.is_unread }"
									:label="t(notification.is_unread ? 'notifications.page.unread' : 'notifications.page.read', 1)"
								/>
								<UBadge v-if="notification.is_mandatory" color="warning" variant="soft" :label="t('notifications.ui.important_badge')" />
							</div>
							<div class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
								<h2 class="min-w-0 break-words text-base sm:text-lg" :class="notification.is_unread ? 'font-semibold text-highlighted' : 'font-medium text-toned'">
									<Link :href="notification.open_url" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
										{{ resolveNotificationTitle(notification, t) }}
									</Link>
								</h2>
								<time :datetime="notification.created_at ?? undefined" :title="formatExactDateTime(notification.created_at)" class="text-xs text-muted">
									{{ formatNotificationTime(notification.created_at, locale, t) }}
								</time>
							</div>
							<p v-if="resolveNotificationDescription(notification, t)" class="mt-1 text-sm text-muted">
								{{ resolveNotificationDescription(notification, t) }}
							</p>
							<ReminderJoiningDetails v-if="notification.payload?.joining_instructions" :instructions="notification.payload.joining_instructions" />
						</div>
						<div class="flex flex-col items-center gap-1" @click.stop>
							<UButton
								color="neutral" variant="ghost"
								:icon="notification.is_unread ? 'i-lucide-mail' : 'i-lucide-mail-open'"
								:aria-label="t(notification.is_unread ? 'notifications.ui.mark_as_read' : 'notifications.page.read', 1) + ' · ' + resolveNotificationTitle(notification, t)"
								:title="t(notification.is_unread ? 'notifications.ui.mark_as_read' : 'notifications.page.read', 1)"
								:disabled="!notification.is_unread || markingRead || loading"
								:loading="markingId === notification.id"
								class="size-10 justify-center rounded-lg"
								:class="notification.is_unread ? 'text-brand-700 dark:text-brand-300' : 'text-muted disabled:opacity-100'"
								@click="markAsRead(notification)"
							/>
							<Link
								:href="notification.open_url"
								:aria-label="t('general.view') + ' · ' + resolveNotificationTitle(notification, t)"
								:title="t('general.view')"
								class="grid size-10 place-items-center rounded-lg text-muted hover:bg-elevated hover:text-highlighted focus-visible:outline-2 focus-visible:outline-brand"
							>
								<UIcon name="i-lucide-arrow-right" class="size-5" aria-hidden="true" />
							</Link>
						</div>
					</div>
				</UCard>
			</div>

			<div v-if="pagination.has_more_pages && (appending || (!failed && !loading))" class="flex flex-col items-center gap-2 pt-2">
				<p v-if="failed" role="alert" class="text-sm text-error">{{ t('notifications.page.load_error') }}</p>
				<UButton
					color="neutral"
					variant="outline"
					icon="i-lucide-chevron-down"
					:loading="loading"
					:disabled="markingRead"
					:label="t(failed ? 'general.try_again' : loading ? 'notifications.page.loading_more' : 'notifications.page.load_more')"
					@click="fetchPage(true)"
				/>
			</div>
		</div>
	</div>
</template>
