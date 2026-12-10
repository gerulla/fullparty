<script setup lang="ts">
import axios from 'axios'
import { router, usePage } from '@inertiajs/vue3'
import { useClipboard } from '@vueuse/core'
import { computed, defineAsyncComponent, onUnmounted, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { RunApplicationFormData, RunApplicationSubmission, SubmittedApplicationData } from '@/Types/ActivityApplications'
import type { AttendeeActivity } from '@/Types/ActivityAttendee'

const ActivityApplicationForm = defineAsyncComponent(() => import('./ActivityApplicationForm.vue'))
const SubmittedApplicationDetails = defineAsyncComponent(() => import('./SubmittedApplicationDetails.vue'))
const ApplicationEditSlideover = defineAsyncComponent(() => import('./ApplicationEditSlideover.vue'))
const props = defineProps<{
    groupSlug: string
    activityId: number
    secretKey?: string | null
    viewUrl?: string | null
    guestAccessToken?: string | null
    disabled?: boolean
}>()
const { t } = useI18n()
const page = usePage()
const { copy, copied } = useClipboard({ legacy: true })
const open = ref(false)
const editRequested = ref(false)
const editing = ref(false)
const saving = ref(false)
const fields = shallowRef<RunApplicationFormData | null>(null)
const submitted = shallowRef<SubmittedApplicationData | null>(null)
const viewing = computed(() => Boolean(props.viewUrl || submitted.value))
const failed = ref(false)
let request: AbortController | undefined

const drawerRequest = computed(() => {
    if (props.disabled) return null
    const params = new URLSearchParams(page.url.split('?')[1]?.split('#')[0] ?? '')
    if (params.get('view') === 'apply') return 'latest'
    return props.viewUrl && params.get('view') === 'application' ? params.get('application_id') || 'latest' : null
})

function applicationUrl(view?: 'status') {
    return route('groups.activities.application', {
        group: props.groupSlug, activity: props.activityId, secretKey: props.secretKey || undefined, view,
    })
}

async function loadApplication() {
    request?.abort()
    const controller = new AbortController()
    request = controller
    fields.value = null
    submitted.value = null
    failed.value = false
    try {
        const config = { headers: { Accept: 'application/json' }, signal: controller.signal }
        if (!props.viewUrl) {
            const { data } = await axios.get<RunApplicationFormData>(applicationUrl(), config)
            if (controller.signal.aborted) return
            if (!data.permissions.has_existing_application) {
                fields.value = data
                return
            }
        }
        const selected = drawerRequest.value
        const { data } = await axios.get<SubmittedApplicationData>(props.viewUrl || applicationUrl('status'), {
            ...config, params: selected && selected !== 'latest' ? { application_id: selected } : undefined,
        })
        if (!controller.signal.aborted) submitted.value = data
    } catch {
        if (!controller.signal.aborted) failed.value = true
    }
}

function setOpen(value: boolean) {
    open.value = value
    if (value) void loadApplication()
    else request?.abort()
}

function toggleDrawer(value: boolean) {
    if (!value && saving.value) return
    setOpen(value)
    if (!value && drawerRequest.value) {
        const url = new URL(page.url, window.location.origin)
        url.searchParams.delete('view')
        url.searchParams.delete('application_id')
        router.replace({ url: url.pathname + url.search + url.hash, preserveScroll: true, preserveState: true })
    }
}

function showSubmitted(result: RunApplicationSubmission) {
    const url = new URL(page.url, window.location.origin)
    url.searchParams.set('view', 'application')
    url.searchParams.set('application_id', String(result.application_id))
    router.replace({
        url: url.pathname + url.search + url.hash,
        preserveScroll: true,
        preserveState: true,
        props: current => ({
            ...current,
            activity: { ...current.activity as AttendeeActivity, pending_application_count: result.pending_application_count },
            viewer_participation: result.viewer_participation,
            guestAccount: result.guestAccount,
        }),
    })
}

watch(drawerRequest, target => {
    if (target) setOpen(true)
}, { immediate: true })

function startEdit() {
    if (!submitted.value?.confirmation.can_edit) return
    editRequested.value = true
    setOpen(false)
}

function afterViewLeave() {
    if (!editRequested.value) return
    editRequested.value = false
    editing.value = true
}

function returnToView(saved: boolean) {
    editing.value = false
    setOpen(true)
    if (saved) router.reload({ only: ['viewer_participation', 'activity'] })
}

onUnmounted(() => request?.abort())
</script>

<template>
    <USlideover :open="open" side="right" :dismissible="!saving" :close="!saving"
        :title="t(viewing ? 'groups.activities.overview.participation.your_application' : 'groups.activities.application.form.title')"
        :description="viewing ? undefined : t('groups.activities.application.form.subtitle')"
        :ui="{ content: 'max-w-4xl bg-elevation-1 sm:rounded-s-2xl dark:bg-elevation-2 dark:[--ui-primary:var(--color-brand-400)]',
            header: 'shrink-0 pe-14 sm:pe-16', body: 'min-h-0 overscroll-contain', close: 'rounded-md' }"
        @update:open="toggleDrawer" @after:leave="afterViewLeave">
        <UButton :disabled="disabled || editRequested || editing" color="primary" block size="lg" variant="solid"
            :icon="viewUrl ? undefined : 'i-lucide-user-round-plus'" class="min-h-11 rounded-lg"
            :label="t(viewUrl ? 'groups.activities.overview.participation.view_application' : 'groups.activities.overview.open_application')" />
        <template #body>
            <SubmittedApplicationDetails v-if="submitted" v-bind="submitted" :group-slug="groupSlug"
                :activity-id="activityId" :secret-key="secretKey" :guest-access-token="guestAccessToken" @edit="startEdit">
                <template v-if="guestAccessToken && viewUrl" #actions>
                    <UAlert color="info" variant="soft" icon="i-lucide-link-2" class="rounded-xl"
                        :title="t('groups.activities.application.confirmation.guest_link_title')"
                        :description="t('groups.activities.application.confirmation.guest_link_description')">
                        <template #actions>
                            <UButton color="neutral" variant="soft" :icon="copied ? 'i-lucide-check' : 'i-lucide-copy'"
                                :label="t(copied ? 'groups.activities.application.confirmation.copy_link_success_title' : 'groups.activities.application.confirmation.copy_link')"
                                @click="copy(viewUrl)" />
                        </template>
                    </UAlert>
                </template>
            </SubmittedApplicationDetails>
            <ActivityApplicationForm v-else-if="fields" embedded :group-slug="groupSlug" :activity-id="activityId"
                :secret-key="secretKey || undefined" :characters="fields.characters" :questions="fields.applicationSchema"
                :squad-options="fields.squadOptions"
                :application="null" :remembered-application-defaults="fields.rememberedApplicationDefaults"
                :accepts-applications="fields.acceptsApplications" :can-apply="fields.permissions.can_apply"
                :can-apply-as-guest="fields.permissions.can_apply_as_guest" :can-edit-application="false"
                :requires-login="fields.permissions.requires_login" :guest-worlds="fields.guestCharacterSearch.worlds"
                @saving="saving = $event" @submitted="showSubmitted" />
            <UAlert v-else-if="failed" color="error" variant="soft" icon="i-lucide-circle-alert"
                :title="t('groups.activities.application.form.load_failed')"
                :actions="[{ label: t('general.try_again'), onClick: loadApplication }]" />
            <div v-else role="status" class="space-y-6">
                <span class="sr-only">{{ t('general.loading') }}</span>
                <USkeleton class="h-11 w-full rounded-md" />
                <USkeleton class="h-32 w-full rounded-md" />
                <USkeleton class="h-20 w-full rounded-md" />
            </div>
        </template>
    </USlideover>
    <ApplicationEditSlideover v-if="editing && submitted" :group-slug="groupSlug" :activity-id="activityId"
        :application-id="submitted.application.id" :secret-key="secretKey" :guest-access-token="guestAccessToken" @closed="returnToView" />
</template>
