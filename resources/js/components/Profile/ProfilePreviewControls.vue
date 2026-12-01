<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import DevelopmentPreviewMenu from '@/components/Shared/DevelopmentPreviewMenu.vue'

defineProps<{ privateView?: boolean; canReplay?: boolean }>()
const emit = defineEmits<{ replay: [] }>()
const page = usePage()
const { t } = useI18n()

function openProfile(asVisitor: boolean) {
    router.visit(route('profile.show', { user: page.props.auth.user.id, ...(asVisitor ? { preview: 'private' } : {}) }))
}
</script>

<template>
    <DevelopmentPreviewMenu v-if="page.props.auth?.user && page.props.theme_preview_enabled === true" :active="privateView" v-slot="{ close }">
        <p class="px-2 pt-1 text-xs font-medium text-muted">{{ t('profile.dev.label') }}</p>
        <UButton icon="i-lucide-user-round" color="neutral" :variant="privateView ? 'ghost' : 'soft'"
            :aria-pressed="!privateView" class="justify-start rounded-md" @click="close(); openProfile(false)">
            {{ t('profile.dev.owner') }}
        </UButton>
        <UButton icon="i-lucide-lock-keyhole" color="neutral" :variant="privateView ? 'soft' : 'ghost'"
            :aria-pressed="!!privateView" class="justify-start rounded-md" @click="close(); openProfile(true)">
            {{ t('profile.dev.private') }}
        </UButton>
        <UButton v-if="!privateView" icon="i-lucide-rotate-ccw" color="neutral" variant="ghost" :disabled="!canReplay"
            class="justify-start rounded-md" @click="close(); emit('replay')">
            {{ t('profile.dev.replay_setup') }}
        </UButton>
        <UButton :href="route('profile.show', { user: 0 })" target="_blank" rel="noopener" color="neutral" variant="ghost"
            icon="i-lucide-file-question-mark" trailing-icon="i-lucide-external-link" class="justify-start rounded-md" @click="close">
            {{ t('profile.dev.unavailable') }}
        </UButton>
    </DevelopmentPreviewMenu>
</template>
