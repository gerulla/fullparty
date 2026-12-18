<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { VisibleJoiningInstructions } from '@/Types/RunJoiningInstructions'
import { validJoiningInvite } from '@/utils/runJoiningInstructions'

const props = defineProps<{ instructions: VisibleJoiningInstructions; compact?: boolean }>()
const { t } = useI18n()
const key = 'notifications.runs.joining.'
const requirements = computed(() => {
    const { gather_minutes, discord_required, voice, channel } = props.instructions
    const items: string[] = []
    if (gather_minutes != null) {
        items.push(gather_minutes === 0 ? t(key + 'at_start') : t(key + 'early', { count: gather_minutes }))
    }
    items.push(t(key + (discord_required ? 'discord_required' : 'discord_optional')))
    const voiceLabel = t(key + voice)
    items.push(channel ? `${voiceLabel} (${channel})` : voiceLabel)
    return items
})
</script>

<template>
    <p v-if="compact" class="mt-1 text-xs leading-5 text-toned wrap-anywhere">{{ requirements.join(' · ') }}</p>
    <div v-else class="mt-3 space-y-2 border-s-2 border-info/50 ps-3 text-sm text-toned">
        <p class="wrap-anywhere">{{ requirements.join(' · ') }}</p>
        <a v-if="instructions.invite_url && validJoiningInvite(instructions.invite_url)" :href="instructions.invite_url"
            target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 font-medium text-highlighted underline underline-offset-2">
            {{ t(key + 'join_discord') }} <UIcon name="i-lucide-external-link" class="size-3.5" />
        </a>
        <p v-if="instructions.extra_steps" class="whitespace-pre-line wrap-anywhere">{{ instructions.extra_steps }}</p>
    </div>
</template>
