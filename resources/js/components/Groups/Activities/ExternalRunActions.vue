<script setup lang="ts">
import axios from 'axios'
import { computed, ref, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useToast } from '@nuxt/ui/composables'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { AttendeeActivity } from '@/Types/ActivityAttendee'
import ExternalRunLink from './ExternalRunLink.vue'

const props = defineProps<{ activity: AttendeeActivity; groupSlug: string }>()
const { t } = useI18n()
const page = usePage()
const toast = useToast()
const following = ref(!!props.activity.is_following)
watch(() => props.activity.is_following, value => { following.value = !!value })
const busy = ref(false)
const params = computed(() => ({ group: props.groupSlug, activity: props.activity.id }))
async function toggleFollow() {
    if (busy.value) return
    busy.value = true
    try {
        const { data } = await axios.request({ url: route('groups.activities.follow', params.value), method: following.value ? 'delete' : 'put' })
        following.value = data.following
    } catch {
        toast.add({ title: t('external_runs.follow_error'), color: 'error' })
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <div class="mt-6 grid gap-3">
        <ExternalRunLink v-if="activity.external_signup_url" purpose="application" :url="activity.external_signup_url" :rules="activity.approved_signup_rules" />
        <div v-if="activity.can_follow" class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
            <span class="text-sm text-muted">{{ t(following ? 'external_runs.following' : 'external_runs.already_applied') }}</span>
            <UButton :to="page.props.auth?.user ? undefined : route('groups.activities.follow.sign-in', params)"
                color="neutral" variant="ghost" size="sm" class="min-h-9 rounded-lg" :loading="busy"
                :icon="following ? 'i-lucide-bell-off' : 'i-lucide-bell'" :label="t(following ? 'external_runs.unfollow' : 'external_runs.follow')"
                @click="page.props.auth?.user && toggleFollow()" />
        </div>
    </div>
</template>
