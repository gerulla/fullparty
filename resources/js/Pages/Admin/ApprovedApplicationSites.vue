<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { useToast } from '@nuxt/ui/composables'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import AdminPageHeader from '@/components/Admin/AdminPageHeader.vue'
import { useConfirmationModal } from '@/composables/useConfirmationModal'
import type { ApprovedApplicationSite } from '@/Types/ApprovedApplicationSites'

defineProps<{ sites: ApprovedApplicationSite[] }>()
const { t, locale } = useI18n()
const toast = useToast()
const confirmation = useConfirmationModal()
const open = ref(false)
const editing = ref<number | null>(null)
const urlLines = ref('')
const form = useForm({ label: '', group_slug: '', urls: [] as string[] })
const title = computed(() => t('navigation.sidebar.approved_application_sites'))
const urlError = computed(() => Object.entries(form.errors).find(([key]) => key === 'urls' || key.startsWith('urls.'))?.[1])

function edit(site?: ApprovedApplicationSite) {
    editing.value = site?.id ?? null
    form.clearErrors()
    form.label = site?.label ?? ''
    form.group_slug = site?.group?.slug ?? ''
    urlLines.value = site?.urls.join('\n') ?? ''
    open.value = true
}

function save() {
    form.urls = urlLines.value.split(/\r?\n/).map(line => line.trim()).filter(Boolean)
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false
            toast.add({ title: t('approved_sites.saved'), color: 'success' })
        },
    }
    if (editing.value === null) {
        form.post(route('admin.application-sites.store', { locale: locale.value }), options)
    } else {
        form.put(route('admin.application-sites.update', { locale: locale.value, site: editing.value }), options)
    }
}

function remove(site: ApprovedApplicationSite) {
    confirmation.open({
        title: t('approved_sites.remove_title', { site: site.label }),
        description: '',
        warningText: t('approved_sites.remove_help'),
        severity: 'warning',
        confirmLabel: t('general.delete'),
        confirmIcon: 'i-lucide-trash-2',
        onConfirm: ({ patch }) => new Promise<boolean>(resolve => {
            patch({ confirmLoading: true })
            router.delete(route('admin.application-sites.destroy', { locale: locale.value, site: site.id }), {
                preserveScroll: true,
                onSuccess: () => {
                    toast.add({ title: t('approved_sites.removed'), color: 'success' })
                    resolve(true)
                },
                onFinish: () => { patch({ confirmLoading: false }); resolve(false) },
            })
        }),
    })
}
</script>

<template>
    <Head :title="title" />
    <div class="mx-auto w-full max-w-5xl space-y-6">
        <AdminPageHeader :title="title" :subtitle="t('approved_sites.description')">
            <UButton icon="i-lucide-plus" :label="t('approved_sites.add')" @click="edit()" />
        </AdminPageHeader>

        <ul v-if="sites.length" class="divide-y divide-default rounded-2xl bg-elevated/50 ring ring-default">
            <li v-for="site in sites" :key="site.id" class="flex items-start justify-between gap-3 p-4 sm:p-5">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h2 class="break-words font-semibold text-highlighted">{{ site.label }}</h2>
                        <span class="inline-flex items-center gap-1.5 text-xs text-muted">
                            <UIcon :name="site.group ? 'i-lucide-users' : 'i-lucide-globe'" />
                            {{ site.group?.name ?? t('approved_sites.all_groups') }}
                        </span>
                    </div>
                    <ul class="mt-2 flex flex-wrap gap-1.5">
                        <li v-for="url in site.urls" :key="url" dir="ltr" class="max-w-full break-all rounded-md bg-elevated px-2 py-1 font-mono text-xs text-toned">{{ url }}</li>
                    </ul>
                </div>
                <div class="flex shrink-0 gap-1">
                    <UButton color="neutral" variant="ghost" icon="i-lucide-pencil" :aria-label="t('general.edit') + ' · ' + site.label" @click="edit(site)" />
                    <UButton color="error" variant="ghost" icon="i-lucide-trash-2" :aria-label="t('general.delete') + ' · ' + site.label" @click="remove(site)" />
                </div>
            </li>
        </ul>
        <p v-else class="rounded-xl border border-dashed border-default p-5 text-sm text-muted">{{ t('approved_sites.empty') }}</p>
    </div>

    <UModal v-model:open="open" :dismissible="!form.processing" :title="t(editing === null ? 'approved_sites.add' : 'approved_sites.edit')"
        :ui="{ content: 'rounded-2xl sm:max-w-lg', footer: 'justify-end' }">
        <template #body>
            <form id="approved-site-form" class="space-y-5" @submit.prevent="save">
                <UFormField :label="t('approved_sites.label')" required :error="form.errors.label">
                    <UInput v-model="form.label" class="w-full" maxlength="80" required placeholder="Google Forms" />
                    <template v-if="form.label.trim()" #help>{{ t('external_runs.apply_on', { site: form.label.trim() }) }} ↗</template>
                </UFormField>
                <UFormField :label="t('approved_sites.urls')" :help="t('approved_sites.urls_help')" :error="urlError" required>
                    <UTextarea v-model="urlLines" dir="ltr" spellcheck="false" :rows="3" :placeholder="'forms.gle\ndocs.google.com/forms'"
                        required class="w-full" :ui="{ base: 'font-mono text-sm' }" />
                </UFormField>
                <UFormField :label="t('approved_sites.group')" :help="t('approved_sites.group_help')" :error="form.errors.group_slug">
                    <UInput v-model="form.group_slug" class="w-full" icon="i-lucide-users" :placeholder="t('approved_sites.all_groups')" />
                </UFormField>
            </form>
        </template>
        <template #footer>
            <UButton color="neutral" variant="outline" :label="t('general.cancel')" :disabled="form.processing" @click="open = false" />
            <UButton form="approved-site-form" type="submit" :label="t('general.save')" :loading="form.processing" />
        </template>
    </UModal>
</template>
