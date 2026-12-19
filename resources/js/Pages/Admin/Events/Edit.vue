<script setup lang="ts">
import { computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import { useI18n } from 'vue-i18n'
import AdminPageHeader from '@/components/Admin/AdminPageHeader.vue'
import SiteEventArtwork from '@/components/Admin/Events/SiteEventArtwork.vue'
import SiteEventGroupPicker from '@/components/Admin/Events/SiteEventGroupPicker.vue'
import SiteEventTrackingSets from '@/components/Admin/Events/SiteEventTrackingSets.vue'
import { useSiteEventEditor } from '@/composables/useSiteEventEditor'
import type { SiteEventEditorProps } from '../../../Types/SiteEvent'
import { localizedValue } from '@/utils/localizedValue'

const props = defineProps<SiteEventEditorProps>()
const { t, locale } = useI18n()
const { form, language, languages, busy, errors, save, transition, remove } = useSiteEventEditor(props)
const title = computed(() => props.event?.translations[language.value]?.title || props.event?.translations.en?.title || t('site_events.create'))
const published = computed(() => Boolean(props.event?.published_at))
const ready = computed(() => props.pages.includes(form.page_key))
const pageOptions = computed(() => [
    { label: t('site_events.no_page'), value: '-' },
    ...props.pages.map(value => ({ label: value, value })),
])
const activities = computed(() => props.activities.map(type => ({
    id: type.id, label: localizedValue(type.name, locale.value),
})).sort((a, b) => a.label.localeCompare(b.label, locale.value)))
const eligible = computed(() => props.activities.filter(type => form.activity_type_ids.includes(type.id)))
const groupOptions = computed(() => props.groupModes.map(value => ({ value, label: t('site_events.modes.' + value) })))
function suggestSlug() {
    if (form.slug || props.event) return
    form.slug = form.translations.en.title.normalize('NFKD').toLowerCase().replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9]+/g, '-').slice(0, 100).replace(/^-|-$/g, '')
}
</script>

<template>
    <Head :title="title" />
    <div class="space-y-5">
        <Link :href="route('admin.events.index')" class="inline-flex items-center gap-1.5 text-sm font-medium text-muted hover:text-highlighted">
            <UIcon name="i-lucide-arrow-left" />{{ t('navigation.admin_panel.events') }}
        </Link>
        <AdminPageHeader :title="title">
            <UBadge :color="published ? 'success' : 'neutral'" variant="subtle">{{ t(published ? 'site_events.published' : 'site_events.draft') }}</UBadge>
            <UButton v-if="event?.published_at && pages.includes(event.page_key ?? '')" :to="route('events.show', { siteEvent: event.slug })"
                icon="i-lucide-external-link" target="_blank" color="neutral" variant="outline" :label="t('site_events.view')" />
        </AdminPageHeader>
        <UAlert v-for="error in errors" :key="error" color="error" variant="soft" :title="error" />
        <form class="space-y-5" @submit.prevent="save">
            <fieldset :disabled="busy" class="grid min-w-0 items-start gap-5 lg:grid-cols-2">
                <section class="admin-panel min-w-0 space-y-4 p-4 sm:p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-semibold">{{ t('site_events.details') }}</h2>
                        <div class="admin-inset flex gap-1 p-1">
                            <UButton v-for="lang in languages" :key="lang" size="xs" color="neutral" :label="lang.toUpperCase()"
                                :variant="lang === language ? 'solid' : 'ghost'" :aria-pressed="lang === language" @click="language = lang" />
                        </div>
                    </div>
                    <UFormField :label="t('site_events.title')" :required="language === 'en'" :error="form.errors['translations.' + language + '.title']">
                        <UInput v-model="form.translations[language].title" :maxlength="160" class="w-full" @blur="suggestSlug" />
                    </UFormField>
                    <UFormField :label="t('site_events.description')" :help="t('site_events.fallback')">
                        <UTextarea v-model="form.translations[language].description" :maxlength="5000" :rows="4" class="w-full" />
                    </UFormField>
                    <UFormField :label="t('site_events.slug')" required :error="form.errors.slug"
                        :help="'/' + locale + '/events/' + (form.slug || '…')">
                        <UInput v-model="form.slug" :maxlength="100" icon="i-lucide-link" class="w-full" />
                    </UFormField>
                    <UFormField :label="t('site_events.page')" :error="form.errors.page_key"
                        :help="ready ? undefined : t(pages.length ? 'site_events.errors.page' : 'site_events.no_pages')">
                        <USelect :model-value="ready ? form.page_key : '-'" :items="pageOptions" class="w-full"
                            :disabled="!pages.length" @update:model-value="form.page_key = $event === '-' ? '' : $event" />
                    </UFormField>
                </section>
                <div class="min-w-0 space-y-5">
                    <section class="admin-panel space-y-4 p-4 sm:p-5">
                        <h2 class="font-semibold">{{ t('site_events.schedule') }}</h2>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <UFormField :label="t('site_events.start')" :error="form.errors.starts_at">
                                <UInput v-model="form.starts_at" type="datetime-local" class="w-full" />
                            </UFormField>
                            <UFormField :label="t('site_events.end')" :error="form.errors.ends_at">
                                <UInput v-model="form.ends_at" type="datetime-local" class="w-full" />
                            </UFormField>
                        </div>
                    </section>
                    <section class="admin-panel space-y-4 p-4 sm:p-5">
                        <h2 class="font-semibold">{{ t('site_events.participation') }}</h2>
                        <UFormField :label="t('site_events.enrollment')">
                            <USelect v-model="form.group_mode" :items="groupOptions" class="w-full" />
                        </UFormField>
                        <SiteEventGroupPicker v-show="form.group_mode === 'selected'" v-model="form.group_ids" :initial="selectedGroups" />
                        <UFormField :label="t('site_events.eligible')" :error="form.errors.activity_type_ids">
                            <USelectMenu v-model="form.activity_type_ids" multiple value-key="id" :items="activities"
                                :placeholder="t('site_events.choose_activity')" class="w-full" />
                        </UFormField>
                        <div v-if="form.activity_type_ids.length" class="flex flex-wrap gap-1.5">
                            <UBadge v-for="id in form.activity_type_ids" :key="id" variant="subtle" color="neutral">
                                {{ activities.find(a => a.id === id)?.label ?? '#' + id }}
                                <UButton size="xs" class="p-0" variant="ghost" color="neutral" icon="i-lucide-x" :aria-label="t('general.remove')"
                                    @click="form.activity_type_ids = form.activity_type_ids.filter(value => value !== id)" />
                            </UBadge>
                        </div>
                        <USwitch v-model="form.public_only" :label="t('site_events.public_only')" />
                        <USwitch v-model="form.allow_external" :label="t('site_events.allow_external')" />
                        <USwitch v-model="form.require_tag" :label="t('site_events.require_tag')" />
                    </section>
                </div>
            </fieldset>
            <fieldset :disabled="busy" class="min-w-0 space-y-5">
                <SiteEventTrackingSets v-model="form.tracking_sets" :stats="stats" :activities="eligible" />
                <SiteEventArtwork v-model="form.images" :fixed-keys="imageKeys" :urls="event?.images" />
            </fieldset>
            <div class="admin-panel sticky bottom-2 z-10 flex flex-wrap items-center gap-2 bg-default p-3 shadow-lg sm:p-4">
                <UButton v-if="event" icon="i-lucide-trash-2" color="error" variant="ghost" :label="t('general.delete')" :disabled="busy" @click="remove" />
                <span class="min-w-0 flex-1"></span>
                <p class="hidden text-sm text-muted md:block">{{ t(published ? 'site_events.live_help' : 'site_events.draft_help') }}</p>
                <UButton type="submit" icon="i-lucide-save" :label="t(published ? 'general.save' : 'site_events.save_draft')" :loading="form.processing" :disabled="busy" />
                <UButton v-if="published" color="warning" variant="outline" :label="t('site_events.unpublish')" :disabled="busy || form.isDirty" @click="transition('unpublish')" />
                <UButton v-else color="success" icon="i-lucide-send" :label="t('site_events.publish')" :disabled="!event || !ready || busy || form.isDirty" @click="transition('publish')" />
            </div>
        </form>
    </div>
</template>
