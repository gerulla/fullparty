<script setup lang="ts">
import { ref } from 'vue'
import { useForm, Link } from '@inertiajs/vue3'
import axios from 'axios'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { ProfileGroup } from '@/Types/Profile'

const props = defineProps<{ userId?: number; featured: ProfileGroup[] }>()
const { t } = useI18n()
const open = ref(false)
const choices = ref<ProfileGroup[]>([])
const loading = ref(false)
const failed = ref(false)
const form = useForm({ groups: [] as number[] })

async function openPicker() {
    if (loading.value) return
    open.value = true
    loading.value = true
    failed.value = false
    form.clearErrors()
    form.groups = props.featured.map(group => group.id)
    try {
        choices.value = (await axios.get<ProfileGroup[]>(route('profile.groups', { user: props.userId }))).data
    } catch {
        failed.value = true
    } finally {
        loading.value = false
    }
}

function toggle(id: number, selected: boolean) {
    form.groups = selected ? [...form.groups, id] : form.groups.filter(item => item !== id)
    form.clearErrors()
}

function save() {
    form.put(route('profile.groups.update', { user: props.userId }), {
        only: ['featuredGroups'], preserveScroll: true, onSuccess: () => { open.value = false },
    })
}
</script>

<template>
    <section>
        <div class="mb-3 flex items-center justify-between gap-3">
            <h2 class="text-xl font-semibold tracking-tight text-highlighted">{{ t(userId ? 'profile.groups' : 'settings.privacy.featured_groups') }}</h2>
            <UButton v-if="userId" icon="i-lucide-pencil" color="neutral" variant="ghost" :label="t('general.edit')" :aria-label="t('profile.choose')" @click="openPicker" />
        </div>
        <p v-if="!featured.length" class="profile-panel flex items-center gap-3 rounded-xl bg-elevation-1 px-5 py-6 text-sm text-muted shadow-sm dark:bg-elevation-3">
            <UIcon name="i-lucide-users" class="size-5 shrink-0" />{{ t(userId ? 'profile.empty_groups' : 'profile.no_featured_groups') }}
        </p>
        <ul v-else class="grid gap-3 md:grid-cols-2">
            <li v-for="group in featured" :key="group.id" class="profile-panel rounded-xl bg-elevation-1 p-5 shadow-sm dark:bg-elevation-3">
                <div class="flex items-center gap-3">
                    <UAvatar :src="group.icon || undefined" :alt="group.name" class="size-12 shrink-0 rounded-xl" />
                    <div class="min-w-0">
                        <Link v-if="group.home_url" :href="group.home_url" class="font-semibold text-highlighted hover:underline wrap-anywhere">{{ group.name }}</Link>
                        <span v-else class="font-semibold text-highlighted wrap-anywhere">{{ group.name }}</span>
                        <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted">
                            <span v-if="group.datacenter">{{ [group.datacenter, group.region].filter(Boolean).join(' · ') }}</span>
                            <UBadge color="neutral" variant="subtle" size="sm">{{ t('groups.common.roles.' + group.role) }}</UBadge>
                        </div>
                    </div>
                </div>
                <div v-if="group.calendar_url || group.resources_url" class="mt-4 flex flex-wrap gap-2 border-t border-muted pt-2">
                    <UButton v-if="group.calendar_url" :to="group.calendar_url" color="neutral" variant="ghost" size="sm" icon="i-lucide-calendar-days" :label="t('profile.calendar')" />
                    <UButton v-if="group.resources_url" :to="group.resources_url" color="neutral" variant="ghost" size="sm" icon="i-lucide-library" :label="t('profile.resources')" />
                </div>
            </li>
        </ul>
        <UModal v-if="userId" v-model:open="open" :title="t('profile.choose')" :description="t('profile.empty_groups')" :ui="{ content: 'rounded-2xl' }">
            <template #body>
                <USkeleton v-if="loading" class="h-16 w-full rounded-lg" />
                <UButton v-else-if="failed" color="neutral" variant="outline" icon="i-lucide-refresh-cw" :label="t('general.try_again')" @click="openPicker" />
                <p v-else-if="!choices.length" class="text-sm text-muted">{{ t('profile.no_memberships') }}</p>
                <div v-else class="max-h-[50dvh] space-y-1 overflow-auto">
                    <label v-for="group in choices" :key="group.id" class="flex cursor-pointer items-center gap-3 rounded-lg p-3 hover:bg-elevation-3 dark:hover:bg-elevation-5">
                        <input type="checkbox" :checked="form.groups.includes(group.id)" :disabled="!form.groups.includes(group.id) && form.groups.length >= 2"
                            class="size-4 accent-brand-600 dark:accent-brand-300" @change="toggle(group.id, ($event.target as HTMLInputElement).checked)" />
                        <UAvatar :src="group.icon || undefined" :alt="group.name" size="sm" /><span>{{ group.name }}</span>
                    </label>
                </div>
                <p v-if="Object.values(form.errors).length" role="alert" class="mt-3 text-sm text-error">{{ Object.values(form.errors)[0] }}</p>
            </template>
            <template #footer>
                <span class="me-auto text-sm tabular-nums text-muted">{{ form.groups.length }} / 2</span>
                <UButton color="neutral" variant="ghost" :label="t('general.cancel')" @click="open = false" />
                <UButton color="brand" :label="t('general.save')" :loading="form.processing" :disabled="loading || failed" @click="save" />
            </template>
        </UModal>
    </section>
</template>
