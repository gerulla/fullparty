<script setup lang="ts">
import axios from 'axios'
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'

const props = defineProps<{ preview?: boolean; allowTest?: boolean; hideDescription?: boolean }>()
const { t } = useI18n()
const state = ref<'loading' | 'off' | 'on' | 'blocked' | 'install' | 'unsupported' | 'unavailable' | 'error'>('loading')
const busy = ref(false)
const feedback = ref('')
let registration: ServiceWorkerRegistration | undefined
let key: Uint8Array<ArrayBuffer>
const testing = ref(false)
defineExpose({ busy })

const canChange = computed(() => ['off', 'on', 'error'].includes(state.value))
const action = computed(() => state.value === 'on' ? 'disable' : state.value === 'error' ? 'retry' : 'enable')

async function refresh() {
    if (props.preview) {
        state.value = 'off'
        return
    }
    const ios = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
    if (ios && !window.matchMedia('(display-mode: standalone)').matches && !(navigator as Navigator & { standalone?: boolean }).standalone) {
        state.value = 'install'
        return
    }
    if (!window.isSecureContext || !('Notification' in window) || !('PushManager' in window) || !('serviceWorker' in navigator)) {
        state.value = 'unsupported'
        return
    }
    try {
        const { data } = await axios.get<{ public_key: string | null; endpoint: string | null }>(route('settings.push.show'))
        if (!data.public_key && !data.endpoint) {
            state.value = 'unavailable'
            return
        }
        if (data.public_key) {
            key = Uint8Array.from(atob(data.public_key.replace(/-/g, '+').replace(/_/g, '/')), char => char.charCodeAt(0))
        }
        await navigator.serviceWorker.register('/fullparty-push.js')
        registration = await navigator.serviceWorker.ready
        const current = await registration.pushManager.getSubscription()
        state.value = data.endpoint && current?.endpoint === data.endpoint && Notification.permission === 'granted'
            ? 'on' : !data.public_key ? 'unavailable' : Notification.permission === 'denied' ? 'blocked' : 'off'
    } catch {
        state.value = 'error'
    }
}

async function change() {
    if (busy.value || !canChange.value) return
    feedback.value = ''
    if (state.value === 'error') {
        state.value = 'loading'
        await refresh()
        return
    }
    const enabling = state.value === 'off'
    if (props.preview) {
        state.value = enabling ? 'on' : 'off'
        return
    }
    if (!registration) return
    busy.value = true
    try {
        if (enabling) {
            // This click is the only entry point that can trigger the native permission dialog.
            const permission = Notification.permission === 'granted' ? 'granted' : await Notification.requestPermission()
            if (permission !== 'granted') {
                if (permission === 'denied') state.value = 'blocked'
                else feedback.value = 'dismissed'
                return
            }
            const existing = await registration.pushManager.getSubscription()
            // Off means this account has no matching device. Replace any previous account's subscription.
            if (existing) await existing.unsubscribe()
            const sub = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key })
            await axios.post(route('settings.push.store'), sub.toJSON())
        } else {
            await axios.delete(route('settings.push.destroy'))
            await (await registration.pushManager.getSubscription())?.unsubscribe()
        }
        state.value = enabling ? 'on' : 'off'
        window.dispatchEvent(new Event('fullparty:push-changed'))
    } catch {
        await refresh()
        feedback.value = 'failed'
    } finally {
        busy.value = false
    }
}

async function sendTest() {
    if (busy.value || testing.value || state.value !== 'on' || props.preview) return
    testing.value = true
    feedback.value = ''
    try {
        await axios.post(route('settings.push.preview'))
        feedback.value = 'test_queued'
    } catch (error) {
        await refresh()
        feedback.value = axios.isAxiosError(error) && error.response?.status === 429 ? 'test_limit' : 'test_failed'
    } finally {
        testing.value = false
    }
}

onMounted(() => {
    void refresh()
    if (!props.preview) window.addEventListener('fullparty:push-changed', refresh)
})
onUnmounted(() => window.removeEventListener('fullparty:push-changed', refresh))
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-default bg-elevation-1 p-4 dark:bg-elevation-3">
        <div class="min-w-40 flex-1">
            <p class="flex items-center gap-2 font-semibold text-highlighted">
                <UIcon name="i-lucide-bell-ring" class="size-4 shrink-0" />
                {{ t('settings.push.title') }}
            </p>
            <p role="status" :class="hideDescription && (state === 'off' || state === 'on') ? 'sr-only' : 'mt-1 text-sm leading-5 text-muted'">
                {{ t('settings.push.' + state) }}
            </p>
            <p v-if="feedback" role="status" class="mt-1 text-sm text-toned">{{ t('settings.push.' + feedback) }}</p>
        </div>
        <div v-if="canChange" class="flex flex-wrap gap-2">
            <UButton v-if="allowTest && state === 'on' && !preview" type="button" icon="i-lucide-send"
                color="neutral" variant="outline" class="min-h-10 rounded-lg" :disabled="busy" :loading="testing"
                :label="t('settings.push.test')" @click="sendTest" />
            <UButton type="button" color="neutral" variant="subtle" class="min-h-10 rounded-lg"
                :loading="busy" :disabled="testing" :label="t('settings.push.' + action)" @click="change" />
        </div>
    </div>
</template>
