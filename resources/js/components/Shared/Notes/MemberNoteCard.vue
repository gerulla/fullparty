<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { MemberNote } from '@/Types/Groups'
import type { useMemberNotes } from '@/composables/useMemberNotes'
import { createDateTimeFormatter } from '@/utils/dateTimeFormat'
import { memberNotePresentation } from '@/utils/memberNotePresentation'
import MemberNoteForm from './MemberNoteForm.vue'
import MemberNoteContextForm from './MemberNoteContextForm.vue'
import ReportButton from '@/components/Shared/Reports/ReportButton.vue'

const props = defineProps<{ note: MemberNote; notes: ReturnType<typeof useMemberNotes>; shared?: boolean }>()
const { t, locale } = useI18n()
const { editingNoteId, addendumNoteId, editingAddendumId, addendumUpdateForm, addendumForm, noteDeleteForm,
    addendumDeleteForm, pendingDeleteNoteId, pendingDeleteAddendumId } = props.notes
const severity = computed(() => memberNotePresentation(props.note.severity))
const author = computed(() => props.note.author?.name ?? t('audit_log.defaults.system'))
const formatter = computed(() => createDateTimeFormatter(locale.value, { dateStyle: 'medium', timeStyle: 'short' }))
const formatDate = (date: string | null) => date ? formatter.value.format(new Date(date)) : t('groups.members.roster.not_available')
</script>

<template>
    <article class="min-w-0 space-y-4 rounded-xl bg-elevation-1 p-4 shadow-sm ring-1 ring-default sm:p-5 dark:bg-elevation-3">
        <header class="flex flex-wrap items-center justify-between gap-2.5">
            <div class="flex min-w-0 items-center gap-2.5">
                <UAvatar :src="note.author?.avatar_url ?? undefined" :alt="author" size="sm" />
                <div class="min-w-0">
                    <p class="text-sm leading-5 font-semibold wrap-anywhere text-highlighted">{{ shared ? note.source_group?.name ?? t('groups.members.notes.unknown_group') : author }}</p>
                    <p class="text-xs leading-5 text-muted">{{ shared ? t('groups.members.notes.shared_from', { author, date: formatDate(note.created_at) }) : formatDate(note.created_at) }}</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-1">
                <UBadge class="rounded-full" :color="severity.color" variant="soft" :icon="severity.icon"
                    :label="t(note.severity === 'commendation' ? 'groups.members.notes.severities.commendation' : `general.severity_levels.${note.severity}`)" />
                <UBadge v-if="!shared && notes.member.value?.notes.can_share && note.is_shared_with_groups" class="rounded-full"
                    color="secondary" variant="soft" icon="i-lucide-globe" :label="t('general.shared')" />
            </div>
        </header>
        <MemberNoteForm v-if="!shared && editingNoteId === note.id" :notes="notes" :editing="note" @cancel="notes.cancelEditNote" />
        <p v-else class="text-base leading-relaxed whitespace-pre-wrap wrap-anywhere text-default">{{ note.body }}</p>

        <section v-if="note.addenda.length || (!shared && addendumNoteId === note.id)" class="space-y-3 border-s-2 border-accented ps-3.5">
            <h4 class="text-sm font-semibold text-highlighted">{{ t('groups.members.notes.addenda.title') }}</h4>
            <div v-for="entry in note.addenda" :key="entry.id" class="space-y-1">
                <p class="text-xs leading-5 text-muted">{{ t('groups.members.notes.addenda.byline', {
                    author: entry.author?.name ?? t('audit_log.defaults.system'), date: formatDate(entry.created_at),
                }) }}</p>
                <MemberNoteContextForm v-if="!shared && editingAddendumId === entry.id" v-model="addendumUpdateForm.body" editing
                    :error="addendumUpdateForm.errors.body" :processing="addendumUpdateForm.processing"
                    @cancel="notes.cancelEditAddendum" @save="notes.submitAddendumUpdate(entry)" />
                <template v-else>
                    <p class="text-sm leading-6 whitespace-pre-wrap wrap-anywhere text-default">{{ entry.body }}</p>
                    <div v-if="!shared && (entry.permissions.can_edit_body || entry.permissions.can_delete)" class="flex flex-wrap gap-1">
                        <UButton v-if="entry.permissions.can_edit_body" color="neutral" variant="ghost" size="sm" class="rounded-lg"
                            icon="i-lucide-pencil" :label="t('general.edit')" @click="notes.openEditAddendum(entry)" />
                        <UButton v-if="entry.permissions.can_delete" color="error" variant="ghost" size="sm" class="rounded-lg"
                            icon="i-lucide-trash-2" :label="t('general.delete')" :loading="addendumDeleteForm.processing && pendingDeleteAddendumId === entry.id"
                            @click="notes.removeAddendum(entry)" />
                    </div>
                </template>
            </div>
            <MemberNoteContextForm v-if="!shared && addendumNoteId === note.id" v-model="addendumForm.body"
                :error="addendumForm.errors.body" :processing="addendumForm.processing" @cancel="notes.cancelAddendum" @save="notes.submitAddendum(note)" />
        </section>
        <footer class="flex flex-wrap items-center gap-1 border-t border-default pt-2.5">
            <UButton v-if="!shared && note.permissions.can_add_addendum && addendumNoteId !== note.id" color="neutral" variant="ghost"
                size="sm" class="rounded-lg" icon="i-lucide-message-square-plus" :label="t('groups.members.notes.actions.add_context')" @click="notes.openAddendum(note)" />
            <UButton v-if="!shared && note.permissions.can_edit_body && editingNoteId !== note.id" color="neutral" variant="ghost"
                size="sm" class="rounded-lg" icon="i-lucide-pencil" :label="t('general.edit')" @click="notes.openEditNote(note)" />
            <UButton v-if="!shared && note.permissions.can_delete" color="error" variant="ghost" size="sm" class="rounded-lg"
                icon="i-lucide-trash-2" :aria-label="t('general.delete')" :title="t('general.delete')"
                :loading="noteDeleteForm.processing && pendingDeleteNoteId === note.id" @click="notes.removeNote(note)" />
            <ReportButton class="ms-auto rounded-lg" :target="{ type: 'member_note', id: note.id, label: t('reports.types.member_note') + ' #' + note.id }" />
        </footer>
    </article>
</template>
