<script setup lang="ts">
import axios from 'axios'
import { onMounted, onUnmounted, ref, shallowRef } from 'vue'
import { useToast } from '@nuxt/ui/composables'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { RunApplicationFormData } from '@/Types/ActivityApplications'
import ActivityApplicationForm from './ActivityApplicationForm.vue'

const props = defineProps<{
    groupSlug: string
    activityId: number
    applicationId: number
    secretKey?: string | null
    guestAccessToken?: string | null
}>()
const emit = defineEmits<{ closed: [saved: boolean] }>()
const { t } = useI18n()
const toast = useToast()
const open = ref(true)
const saving = ref(false)
const fields = shallowRef<RunApplicationFormData | null>(null)
const loadFailed = ref(false)
let request: AbortController | undefined
let outcome: 'saved' | 'failed' | 'locked' | undefined

function closeEditor(result?: typeof outcome) {
    request?.abort()
    outcome = result
    open.value = false
}

function afterLeave() {
    if (outcome === 'saved') {
        toast.add({ color: 'success', icon: 'i-lucide-check', title: t('groups.activities.application.confirmation.updated_title') })
    } else if (outcome === 'failed') {
        toast.add({ color: 'error', icon: 'i-lucide-circle-alert', title: t('groups.activities.application.form.update_failed') })
    } else if (outcome === 'locked') {
        toast.add({ color: 'warning', icon: 'i-lucide-lock-keyhole', title: t('groups.activities.application.form.locked_title') })
    }
    emit('closed', outcome === 'saved')
}

async function loadFields() {
    request?.abort()
    const controller = new AbortController()
    request = controller
    loadFailed.value = false
    const url = route(props.guestAccessToken ? 'groups.activities.application.edit-guest' : 'groups.activities.application', {
        group: props.groupSlug, activity: props.activityId, secretKey: props.secretKey || undefined,
        accessToken: props.guestAccessToken || undefined,
    })
    try {
        const { data } = await axios.get<RunApplicationFormData>(url, {
            signal: controller.signal, headers: { Accept: 'application/json' },
        })
        if (controller.signal.aborted) return
        if (data.application?.id !== props.applicationId || !data.permissions.can_edit_application) {
            closeEditor('locked')
            return
        }
        fields.value = data
    } catch (error) {
        if (controller.signal.aborted) return
        if (axios.isAxiosError(error) && [403, 404].includes(error.response?.status ?? 0)) closeEditor('locked')
        else loadFailed.value = true
    }
}

onMounted(loadFields)
onUnmounted(() => request?.abort())
</script>

<template>
    <USlideover :open="open" side="right" :title="t('groups.activities.application.confirmation.edit_application')"
        :dismissible="!saving" :close="!saving"
        :ui="{ content: 'max-w-4xl bg-elevation-1 sm:rounded-s-2xl dark:bg-elevation-2 dark:[--ui-primary:var(--color-brand-400)]',
            header: 'shrink-0 pe-14 sm:pe-16', body: 'min-h-0 overscroll-contain', close: 'rounded-md' }"
        @update:open="value => { if (!value && !saving) closeEditor() }" @after:leave="afterLeave">
        <template #body>
            <ActivityApplicationForm v-if="fields?.application" embedded :group-slug="groupSlug" :activity-id="activityId"
                :secret-key="secretKey || undefined" :guest-access-token="guestAccessToken || undefined"
                :questions="fields.applicationSchema" :characters="fields.characters" :application="fields.application"
                :squad-options="fields.squadOptions"
                :remembered-application-defaults="null" :guest-worlds="fields.guestCharacterSearch.worlds"
                :accepts-applications="fields.acceptsApplications" :requires-login="fields.permissions.requires_login"
                :can-apply="fields.permissions.can_apply" :can-apply-as-guest="fields.permissions.can_apply_as_guest"
                :can-edit-application="fields.permissions.can_edit_application" @saving="saving = $event"
                @edit-finished="closeEditor($event ? 'saved' : 'failed')" />
            <UAlert v-else-if="loadFailed" color="error" variant="soft" icon="i-lucide-circle-alert"
                :title="t('groups.activities.application.form.load_failed')"
                :actions="[{ label: t('general.try_again'), onClick: loadFields }]" />
            <div v-else role="status" class="space-y-6">
                <span class="sr-only">{{ t('general.loading') }}</span>
                <USkeleton class="h-12 w-full rounded-lg" />
                <USkeleton class="h-32 w-full rounded-lg" />
            </div>
        </template>
    </USlideover>
</template>
