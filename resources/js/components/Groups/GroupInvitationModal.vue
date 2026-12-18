<script setup lang="ts">
import { computed, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDateTimeFormat } from '@/composables/useDateTimeFormat'
import type { GroupInvitePageProps } from '../../Types/GroupInvitations'

const props = defineProps<GroupInvitePageProps & {
    authenticated: boolean
    pending: 'accept' | 'decline' | null
    error?: string
}>()
defineEmits<{ accept: []; decline: []; exit: []; openGroup: [] }>()
const { t } = useI18n()
const { formatDateTime } = useDateTimeFormat()
const heading = useTemplateRef<HTMLHeadingElement>('heading')
function focusHeading(event: Event) {
    if (!heading.value) return
    event.preventDefault()
    heading.value.focus({ preventScroll: true })
}
const member = computed(() => props.group.current_user_is_member && !props.group.current_user_is_banned)
const available = computed(() => props.invite.can_accept && !member.value)
const message = computed(() => {
    if (props.group.current_user_is_banned) return t('group_invitations.banned')
    if (member.value) return t('groups.invite.messages.already_member')
    if (available.value) return ''
    if (props.invite.is_personal && props.invite.status !== 'pending') return t(`group_invitations.states.${props.invite.status}`)
    return t('groups.invite.states.expired')
})
</script>

<template>
    <UModal :open="true" :dismissible="false" :close="false" :title="group.name" :description="t('groups.invite.title')" :content="{ onOpenAutoFocus: focusHeading }"
        :ui="{
            overlay: 'bg-transparent! backdrop-blur-[6px]',
            content: 'w-[calc(100vw-2rem)] max-w-[29rem] max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl bg-elevation-1 font-inter ring-1 ring-black/5 shadow-2xl dark:bg-elevation-3 dark:ring-white/10 dark:[--ui-primary:var(--color-brand-400)]',
        }">
        <template #content>
            <div>
                <div class="relative h-32 overflow-hidden bg-elevated sm:h-40">
                    <img :src="group.banner_image_url || '/default-homepage-bg.jpg'" alt="" fetchpriority="high" class="size-full object-cover">
                    <div class="absolute inset-0 bg-gradient-to-b from-black/40 via-transparent to-black/10" />
                    <span class="absolute top-4 left-5 inline-flex items-center gap-2 rounded-full bg-black/65 px-3 py-1.5 text-xs font-semibold text-white sm:left-6">
                        <UIcon name="i-lucide-mail-open" class="size-4" />{{ t('groups.invite.title') }}
                    </span>
                </div>
                <div class="px-5 pb-5 sm:px-6 sm:pb-6">
                    <UAvatar :src="group.profile_picture_url || undefined" :alt="group.name"
                        class="relative -mt-7 mb-3 size-16 rounded-xl bg-elevation-2 text-xl font-bold text-highlighted ring-4 ring-elevation-1 dark:bg-elevation-5 dark:ring-elevation-3" />
                    <h2 ref="heading" tabindex="-1" class="text-2xl leading-tight font-bold text-highlighted outline-none [overflow-wrap:anywhere]">{{ group.name }}</h2>
                    <p v-if="group.description" class="mt-2 text-sm leading-relaxed text-toned [overflow-wrap:anywhere]">{{ group.description }}</p>
                    <dl class="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm">
                        <div class="flex items-center gap-1.5">
                            <dt class="flex"><UIcon name="i-lucide-users" class="size-4 text-muted" /><span class="sr-only">{{ t('general.members') }}</span></dt>
                            <dd>{{ t('groups.invite.members', group.member_count) }}</dd>
                        </div>
                        <div v-if="group.datacenter" class="flex items-center gap-1.5">
                            <dt class="flex"><UIcon name="i-lucide-globe" class="size-4 text-muted" /><span class="sr-only">{{ t('general.datacenter') }}</span></dt>
                            <dd>{{ group.datacenter }}</dd>
                        </div>
                    </dl>
                    <div class="mt-5 space-y-4 border-t border-default pt-4">
                        <UAlert v-if="message" :color="member ? 'success' : 'neutral'" variant="subtle"
                            :icon="member ? 'i-lucide-circle-check' : 'i-lucide-info'" :title="message" class="rounded-lg" />
                        <p v-else-if="invite.is_personal" class="text-sm text-toned">
                            {{ t('group_invitations.personal_notice') }}
                        </p>
                        <p v-else-if="!authenticated" class="text-sm text-toned">{{ t('groups.invite.messages.guest') }}</p>
                        <p v-if="available && invite.expires_at" class="flex items-center gap-2 text-xs text-muted">
                            <UIcon name="i-lucide-clock-3" class="size-4 shrink-0" />
                            {{ t('group_invitations.expires', { date: formatDateTime(invite.expires_at) }) }}
                        </p>
                        <UAlert v-if="error" color="error" variant="subtle" icon="i-lucide-circle-alert" :title="error" role="alert" />
                        <div v-if="available" class="flex flex-wrap gap-2">
                            <UButton color="neutral" variant="soft" :label="t('groups.invite.actions.decline')"
                                class="min-h-11 justify-center rounded-lg px-5" :loading="pending === 'decline'" :disabled="pending === 'accept'" @click="$emit('decline')" />
                            <UButton color="primary" :icon="authenticated ? 'i-lucide-user-round-plus' : 'i-lucide-log-in'"
                                :label="authenticated ? t('groups.invite.actions.accept') : t('groups.invite.actions.sign_in')"
                                class="min-h-11 flex-1 justify-center rounded-lg px-5" :loading="pending === 'accept'" :disabled="pending === 'decline'" @click="$emit('accept')" />
                        </div>
                        <UButton v-else-if="member" color="primary" trailing-icon="i-lucide-arrow-right"
                            :label="t('groups.invite.actions.open_dashboard')" class="min-h-11 w-full justify-center rounded-lg" @click="$emit('openGroup')" />
                        <UButton v-else color="neutral" variant="soft" trailing-icon="i-lucide-arrow-right"
                            :label="t(authenticated ? 'runs.search.finder.groups' : 'runs.search.finder.runs')"
                            class="min-h-11 w-full justify-center rounded-lg" @click="$emit('exit')" />
                    </div>
                </div>
            </div>
        </template>
    </UModal>
</template>
