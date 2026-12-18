<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { CharacterPickerOption } from '@/Types/Characters'
import { useAppearance } from '@/composables/useAppearance'

const props = defineProps<{ character: CharacterPickerOption; selected?: boolean }>()
const { t } = useI18n()
const { isDark } = useAppearance()
const verification = computed(() => {
    if (props.character.claimed_at) return { state: 'claimed', color: 'brand', icon: 'i-lucide-star' } as const
    if (props.character.verified_at) return { state: 'verified', color: 'success', icon: 'i-lucide-check' } as const
    return { state: 'unverified', color: 'error', icon: 'i-lucide-x' } as const
})
</script>

<template>
    <div class="flex min-w-0 flex-1 items-center justify-between gap-2 text-left">
        <UUser :name="character.name" size="lg" class="min-w-0 flex-1"
            :avatar="{ src: character.avatar_url || undefined, loading: 'lazy', icon: 'i-lucide-image' }"
            :chip="selected ? { color: 'success', position: 'top-right' } : false"
            :description="[character.world, character.datacenter].filter(Boolean).join(' - ')"
            :ui="{ wrapper: 'min-w-0', name: 'flex items-center gap-1.5', description: 'truncate' }">
            <template #name>
                <span class="truncate">{{ character.name }}</span>
                <UTooltip v-if="character.is_primary" :text="t('dashboard.character_selector.primary_character')">
                    <span class="inline-flex shrink-0">
                        <UIcon name="i-boxicons-crown-filled" class="size-4 text-gold" />
                        <span class="sr-only">{{ t('dashboard.character_selector.primary_character') }}</span>
                    </span>
                </UTooltip>
            </template>
        </UUser>
        <UBadge class="shrink-0 rounded-md dark:[--ui-brand:var(--color-brand-400)]"
            :variant="isDark ? 'outline' : 'solid'" size="sm" :color="verification.color" :leading-icon="verification.icon"
            :label="t(`characters.verification_guide.states.${verification.state}.title`)" />
    </div>
</template>
