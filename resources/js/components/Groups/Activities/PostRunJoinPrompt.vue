<script setup lang="ts">
import axios from 'axios'
import { router } from '@inertiajs/vue3'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { PostRunJoinSuggestion } from '@/Types/ActivityAttendee'

const props = defineProps<{ suggestion: PostRunJoinSuggestion; groupName: string }>()
const { t } = useI18n()
const visible = ref(false)
const busy = ref(false)
const failed = ref(false)
onMounted(async () => {
    try {
        const { data } = await axios.post(props.suggestion.presented_url)
        visible.value = data.show_prompt
    } catch { /* The next visit can claim the suggestion. */ }
})
async function dismiss() {
    busy.value = true
    try {
        await axios.post(props.suggestion.dismiss_url)
        visible.value = false
    } catch {
        failed.value = true
    } finally { busy.value = false }
}
function join() {
    busy.value = true
    router.post(props.suggestion.join_url, { redirect_to: 'dashboard' }, {
        onError: () => { failed.value = true },
        onFinish: () => { busy.value = false },
    })
}
</script>

<template>
    <section v-if="visible" class="flex flex-wrap items-center gap-3 rounded-xl bg-primary/10 p-4">
        <UIcon name="i-lucide-users-round" class="size-6 text-primary" />
        <p class="min-w-0 flex-1 text-base font-semibold text-highlighted">{{ t('run_operations.join_prompt', { group: groupName }) }}</p>
        <div class="flex gap-2">
            <UButton color="neutral" variant="ghost" :disabled="busy" :label="t('run_operations.dismiss')" @click="dismiss" />
            <UButton class="rounded-lg" :disabled="busy" :label="t('run_operations.join')" @click="join" />
        </div>
        <p v-if="failed" role="alert" class="w-full text-sm text-error">{{ t('run_operations.save_error') }}</p>
    </section>
</template>
