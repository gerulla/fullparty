<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { validJoiningInvite } from '@/utils/runJoiningInstructions'
import type { VisibleJoiningInstructions } from '@/Types/RunJoiningInstructions'

defineProps<{ instructions: VisibleJoiningInstructions; datacenter: string | null }>()
const { t } = useI18n()
const key = 'groups.activities.joining.'
</script>

<template>
    <dl class="grid min-w-0 grid-cols-2 gap-x-4 gap-y-3 text-sm">
        <div>
            <dt class="flex items-center gap-1.5 text-muted"><UIcon name="i-lucide-database" />{{ t('groups.activities.create.summary.datacenter') }}</dt>
            <dd class="mt-1 font-medium text-highlighted">{{ datacenter || '—' }}</dd>
        </div>
        <div v-if="instructions.gather_minutes != null">
            <dt class="flex items-center gap-1.5 text-muted in-[.joining-highlight]:me-5"><UIcon name="i-lucide-clock-3" />{{ t(key + 'gather') }}</dt>
            <dd class="mt-1 font-medium text-highlighted">
                {{ instructions.gather_minutes === 0 ? t(key + 'at_start') : t(key + 'early', { count: instructions.gather_minutes }) }}
            </dd>
        </div>
        <div class="col-start-1">
            <dt class="flex items-center gap-1.5 text-muted"><UIcon name="ic:baseline-discord" class="size-4 shrink-0" />Discord</dt>
            <dd class="mt-1 font-medium text-highlighted">{{ t(key + (instructions.discord_required ? 'required' : 'none')) }}</dd>
            <dd v-if="instructions.invite_url && validJoiningInvite(instructions.invite_url)" class="mt-1">
                <UButton :to="instructions.invite_url" target="_blank" rel="noopener noreferrer" color="neutral" variant="subtle"
                    trailing-icon="i-lucide-external-link" size="sm" class="rounded-lg">{{ t(key + 'join_discord') }}</UButton>
            </dd>
        </div>
        <div>
            <dt class="flex items-center gap-1.5 text-muted"><UIcon name="i-lucide-headphones" />{{ t(key + 'voice') }}</dt>
            <dd class="mt-1 font-medium text-highlighted">{{ t(key + instructions.voice) }}</dd>
            <dd v-if="instructions.channel" class="mt-1 wrap-anywhere text-toned">{{ instructions.channel }}</dd>
        </div>
        <div v-if="instructions.extra_steps" class="col-span-full border-t border-default/50 pt-3">
            <dt class="font-medium text-highlighted">{{ t(key + 'extra') }}</dt>
            <dd class="mt-1 whitespace-pre-line wrap-anywhere text-toned">{{ instructions.extra_steps }}</dd>
        </div>
    </dl>
</template>
