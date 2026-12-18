<script setup lang="ts">
import { computed, ref } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import GroupDashboardLayout from '@/Layouts/GroupDashboardLayout.vue'
import GroupInvitationBackdrop from '@/components/Groups/GroupInvitationBackdrop.vue'
import GroupInvitationModal from '@/components/Groups/GroupInvitationModal.vue'
import SeoHead from '@/components/Shared/SeoHead.vue'
import type { GroupInvitePageProps } from '../../Types/GroupInvitations'

defineOptions({ layout: GroupDashboardLayout })
const props = defineProps<GroupInvitePageProps>()
const { t } = useI18n()
const page = usePage()
const authenticated = computed(() => Boolean(page.props.auth?.user))
const pending = ref<'accept' | 'decline' | null>(null)

function exitInvitation() {
    router.visit(authenticated.value ? route('groups.index') : route('dashboard.runs.index'))
}

function respond(action: 'accept' | 'decline') {
    if (pending.value || !props.invite.can_accept || props.group.current_user_is_member) return
    if (action === 'decline' && !props.invite.is_personal) return exitInvitation()
    if (!authenticated.value) return router.visit(route('login', { invite: props.invite.token }))

    pending.value = action
    router.post(route(`groups.invites.${action}`, props.invite.token), {}, {
        onFinish: () => { pending.value = null },
    })
}
</script>

<template>
    <SeoHead :title="t('groups.invite.title')" :description="t('meta.seo.invite.description')" noindex />
    <GroupInvitationBackdrop :group="group" />
    <GroupInvitationModal :group="group" :invite="invite" :authenticated="authenticated" :pending="pending"
        :error="page.props.errors?.invite || page.props.errors?.quota"
        @accept="respond('accept')" @decline="respond('decline')" @exit="exitInvitation"
        @open-group="router.visit(route('groups.dashboard', group.slug))" />
</template>
