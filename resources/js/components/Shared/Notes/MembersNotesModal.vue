<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { breakpointsTailwind, useBreakpoints } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import UModal from '@nuxt/ui/components/Modal.vue'
import USlideover from '@nuxt/ui/components/Slideover.vue'
import type { useMemberNotes } from '@/composables/useMemberNotes'
import ReportButton from '@/components/Shared/Reports/ReportButton.vue'
import MemberNoteCard from './MemberNoteCard.vue'
import MemberNoteForm from './MemberNoteForm.vue'

const props = defineProps<{ notes: ReturnType<typeof useMemberNotes> }>()
const { t } = useI18n()
const { member, isLoading, hasLoadError, isNotesModalOpen, noteForm } = props.notes
const bottom = useBreakpoints(breakpointsTailwind).smaller('xl')
const composing = ref(false)
const characters = computed(() => [...(member.value?.characters ?? [])].sort((a, b) => Number(b.is_primary) - Number(a.is_primary)))
watch(() => member.value?.id, () => { composing.value = false })

function cancelCreate() {
    composing.value = false
    noteForm.reset()
    noteForm.clearErrors()
}
</script>

<template>
    <component :is="bottom ? USlideover : UModal" :open="isNotesModalOpen"
        v-bind="bottom ? { side: 'bottom' } : {}"
        :title="member ? t('groups.members.notes.modal.title', { name: member.name }) : t('general.notes')"
        :description="t('groups.members.notes.modal.subtitle')" @update:open="notes.handleNotesModalOpenChange"
        :ui="{
            content: ['flex flex-col overflow-hidden divide-y-0 bg-elevation-1 shadow-xl dark:bg-elevation-2 dark:[--ui-primary:var(--color-brand-400)]',
                bottom ? 'mx-auto h-[92dvh] max-h-[92dvh] w-full max-w-3xl rounded-t-2xl' : 'max-h-[min(52rem,90dvh)] sm:max-w-3xl rounded-2xl'],
            header: 'relative shrink-0 border-b border-default px-5 py-4 pe-16 sm:px-7 sm:py-5 sm:pe-16',
            wrapper: 'min-w-0', title: 'text-xl font-semibold leading-tight tracking-tight wrap-anywhere sm:text-2xl',
            description: 'mt-1.5 text-sm leading-5 text-muted', close: 'end-4 top-4 rounded-lg sm:end-6 sm:top-5',
            body: 'min-h-0 flex-1 overflow-y-auto overscroll-contain bg-elevation-2/55 p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] sm:p-7 dark:bg-elevation-1',
        }">
        <template #body>
            <div v-if="isLoading" class="space-y-4" role="status" :aria-label="t('general.loading')">
                <USkeleton class="h-12 w-56 max-w-full rounded-xl" />
                <USkeleton class="h-6 w-40 rounded-md" />
                <USkeleton v-for="i in 2" :key="i" class="h-32 w-full rounded-xl" />
            </div>
            <UAlert v-else-if="hasLoadError" class="rounded-xl" color="error" variant="subtle" icon="i-lucide-triangle-alert"
                :title="t('groups.members.notes.load_error')"
                :actions="[{ label: t('groups.members.activity_summary.retry'), onClick: notes.reloadMemberNotes }]" />
            <template v-else-if="member?.notes.can_view">
                <section class="mb-6 flex flex-wrap items-start justify-between gap-3 border-b border-default pb-5">
                    <div class="min-w-0 space-y-2">
                        <h3 class="text-sm font-medium text-toned">{{ t('groups.members.roster.characters_label') }}</h3>
                        <div v-if="characters[0]" class="flex items-center gap-2.5">
                            <UAvatar :src="characters[0].avatar_url ?? undefined" :alt="characters[0].name" size="md" />
                            <div class="min-w-0">
                                <p class="font-semibold wrap-anywhere text-highlighted">{{ characters[0].name }}</p>
                                <p class="text-sm text-muted">{{ [characters[0].world, characters[0].datacenter].filter(Boolean).join(' · ') }}</p>
                            </div>
                        </div>
                        <p v-else class="text-sm text-muted">{{ t('groups.members.roster.no_characters') }}</p>
                        <details v-if="characters.length > 1" class="group">
                            <summary class="inline-flex cursor-pointer list-none items-center gap-1 rounded-md py-1 text-sm font-medium text-primary focus-visible:outline-2">
                                <UIcon name="i-lucide-chevron-right" class="size-4 group-open:rotate-90" />
                                {{ t('groups.members.roster.characters_label') }} (+{{ characters.length - 1 }})
                            </summary>
                            <ul class="mt-2 space-y-2">
                                <li v-for="character in characters.slice(1)" :key="character.id" class="flex items-center gap-2">
                                    <UAvatar :src="character.avatar_url ?? undefined" :alt="character.name" size="xs" />
                                    <span class="text-sm wrap-anywhere">{{ character.name }} <span class="text-muted">{{ [character.world, character.datacenter].filter(Boolean).join(' · ') }}</span></span>
                                </li>
                            </ul>
                        </details>
                    </div>
                    <ReportButton v-if="member.can_report_profile" class="rounded-lg"
                        :target="{ type: 'profile', id: member.id, label: member.name }" label-key="reports.report_profile" />
                </section>

                <section class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <h3 class="text-lg font-semibold tracking-tight text-highlighted">{{ t('groups.members.notes.sections.current_group.title') }}</h3>
                            <UBadge color="neutral" variant="soft" class="rounded-full tabular-nums" :label="String(member.notes.current_group_count)" />
                        </div>
                        <UButton v-if="member.notes.can_add && !composing" class="rounded-lg" icon="i-lucide-plus"
                            :label="t('groups.members.notes.create.title')" @click="composing = true" />
                    </div>
                    <div v-if="composing && member.notes.can_add" class="rounded-xl bg-elevation-1 p-4 ring-1 ring-primary/40 sm:p-5 dark:bg-elevation-3">
                        <MemberNoteForm :notes="notes" @cancel="cancelCreate" />
                    </div>
                    <MemberNoteCard v-for="note in member.notes.current_group" :key="note.id" :note="note" :notes="notes" />
                    <p v-if="!member.notes.current_group.length && !composing" class="flex items-center gap-3 rounded-xl border border-dashed border-default px-4 py-6 text-sm text-muted">
                        <UIcon name="i-lucide-notebook" class="size-5 shrink-0" />
                        {{ t('groups.members.notes.sections.current_group.empty') }}
                    </p>
                </section>
                <section v-if="member.notes.can_share" class="mt-7 space-y-3">
                    <div class="flex items-center gap-2">
                        <h3 class="text-lg font-semibold tracking-tight text-highlighted">{{ t('groups.members.notes.sections.shared.title') }}</h3>
                        <UBadge color="neutral" variant="soft" class="rounded-full tabular-nums" :label="String(member.notes.shared_count)" />
                    </div>
                    <MemberNoteCard v-for="note in member.notes.shared" :key="note.id" :notes="notes" :note="note" shared />
                    <p v-if="!member.notes.shared.length" class="text-sm text-muted">{{ t('groups.members.notes.sections.shared.empty') }}</p>
                </section>
            </template>
            <div v-else class="space-y-4">
                <UAlert class="rounded-xl" color="neutral" variant="soft" icon="i-lucide-eye-off" :title="t('groups.members.notes.hidden')" />
                <ReportButton v-if="member?.can_report_profile" class="rounded-lg"
                    :target="{ type: 'profile', id: member.id, label: member.name }" label-key="reports.report_profile" />
            </div>
        </template>
    </component>
</template>
