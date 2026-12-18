<script setup lang="ts">
import axios from 'axios'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import { useToast } from '@nuxt/ui/composables'
import type { RunInviteCandidate } from '@/Types/ActivityManagement'
import PostRunAttendeeIdentity from './PostRunAttendeeIdentity.vue'

const props = defineProps<{ groupSlug: string; activityId: number; automatic?: boolean; previewData?: { non_member_count: number; candidates: RunInviteCandidate[] } }>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const toast = useToast()
const key = 'run_operations.'
const candidates = ref<RunInviteCandidate[]>([])
const selected = ref<number[]>([])
const attendance = ref<number | null>(null)
const loading = ref(true)
const promptClaimed = ref(false)
const abort = new AbortController()
onBeforeUnmount(() => abort.abort())
const visible = computed({
    get: () => open.value && (!props.automatic || promptClaimed.value),
    set: (value: boolean) => { open.value = value },
})
const sending = ref(false)
const error = ref('')
const eligible = computed(() => candidates.value.filter(candidate => candidate.can_invite))
const allSelected = computed(() => eligible.value.length > 0 && selected.value.length === eligible.value.length)

async function load() {
    loading.value = true
    error.value = ''
    try {
        const data = props.previewData ?? (await axios.get(route('groups.activities.follow-up.show', [props.groupSlug, props.activityId]), { signal: abort.signal })).data.data
        attendance.value = data?.non_member_count ?? null
        candidates.value = [...(data?.candidates ?? [])].sort((a: RunInviteCandidate, b: RunInviteCandidate) =>
            (a.characters[0]?.name ?? '').localeCompare(b.characters[0]?.name ?? ''))
        selected.value = selected.value.filter(id => eligible.value.some(person => person.user_id === id))
        if (props.automatic && !promptClaimed.value) {
            if (data?.kind === 'invite_participants' && data.should_prompt && data.presented_url) {
                const claim = await axios.post(data.presented_url, {}, { signal: abort.signal })
                promptClaimed.value = claim.data.show_prompt === true
            }
            if (props.automatic && !promptClaimed.value) open.value = false
        }
    } catch {
        if (abort.signal.aborted) return
        if (props.automatic && !promptClaimed.value) open.value = false
        else error.value = t(key + 'load_error')
    } finally {
        loading.value = false
    }
}

async function send() {
    if (!selected.value.length || sending.value) return
    if (props.previewData) {
        toast.add({ title: t(key + 'preview_finished'), color: 'success', icon: 'i-lucide-check' })
        open.value = false
        return
    }
    sending.value = true
    error.value = ''
    try {
        await axios.post(route('groups.activities.follow-up.invites.store', [props.groupSlug, props.activityId]), { user_ids: selected.value })
        toast.add({ title: t(key + 'sent', { count: selected.value.length }), color: 'success', icon: 'i-lucide-mail-check' })
        open.value = false
    } catch (reason) {
        const message = axios.isAxiosError(reason) ? Object.values(reason.response?.data?.errors ?? {}).flat()[0] : null
        await load()
        error.value = typeof message === 'string' ? message : t(key + 'send_error')
    } finally {
        sending.value = false
    }
}
onMounted(load)
</script>

<template>
    <UModal v-model:open="visible" :title="t(key + 'invite')" :description="t(key + 'invite_expiry')" :dismissible="!sending" :close="!sending"
        :ui="{ content: 'rounded-2xl sm:max-w-2xl dark:[--ui-primary:var(--color-brand-400)]', body: 'space-y-4 overflow-y-auto', footer: 'justify-end' }">
        <template #body>
            <p class="text-sm leading-relaxed text-toned">{{ t(key + 'invite_intro') }}</p>
            <p v-if="previewData" class="text-sm text-muted">{{ t(key + 'preview_sample') }}</p>
            <UAlert v-if="error" color="error" variant="soft" icon="i-lucide-circle-alert" :title="error">
                <template #actions><UButton variant="link" :label="t('groups.activities.management.messages.retry')" @click="load" /></template>
            </UAlert>
            <USkeleton v-if="loading" class="h-24 rounded-xl" />
            <p v-if="!loading && attendance !== null" class="rounded-xl bg-elevated px-4 py-3 text-base font-semibold text-highlighted">
                {{ t(key + 'attendance', { count: attendance }) }}
            </p>
            <template v-if="!loading && candidates.length">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold text-highlighted">{{ t(key + 'attendees', { count: eligible.length }) }}</h3>
                    <UButton v-if="eligible.length" color="neutral" variant="soft" size="sm" class="rounded-lg"
                        :disabled="sending" :label="t(key + (allSelected ? 'clear' : 'select_all'))"
                        @click="selected = allSelected ? [] : eligible.map(person => person.user_id)" />
                </div>
                <div class="space-y-1.5">
                    <label v-for="person in candidates" :key="person.user_id"
                        class="flex min-h-14 items-center gap-3 rounded-xl px-3 py-2 ring-1 ring-inset"
                        :class="selected.includes(person.user_id) ? 'bg-primary/10 ring-primary/50' : 'bg-elevated ring-default'">
                        <span class="min-w-0 flex-1 space-y-2">
                            <PostRunAttendeeIdentity v-for="character in person.characters" :key="character.id" :character="character" :user-id="person.user_id" />
                        </span>
                        <input v-if="person.can_invite" v-model="selected" type="checkbox" :value="person.user_id" :disabled="sending"
                            class="size-4 shrink-0 accent-primary" />
                        <span v-else class="max-w-20 text-end text-xs font-medium text-muted sm:max-w-none">{{ t(key + (person.invitation?.status === 'declined' ? 'declined' : 'unavailable')) }}</span>
                    </label>
                </div>
            </template>
            <p v-else-if="!loading && !error" class="rounded-xl bg-elevated p-4 text-sm text-toned">{{ t(key + 'no_attendees') }}</p>
        </template>
        <template #footer>
            <UButton color="neutral" variant="ghost" :disabled="sending" :label="t('general.cancel')" @click="open = false" />
            <UButton class="rounded-lg" icon="i-lucide-send" :disabled="!selected.length || loading" :loading="sending"
                :label="t(key + 'send', { count: selected.length })" @click="send" />
        </template>
    </UModal>
</template>
