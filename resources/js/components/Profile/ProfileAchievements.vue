<script setup lang="ts">
import { computed, ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import ProfileAchievementCard from '@/components/Profile/ProfileAchievementCard.vue'
import type { AchievementType, ProfileAchievementsData } from '@/Types/Profile'

const props = defineProps<{ userId?: number; achievements: ProfileAchievementsData }>()
const { t, locale } = useI18n()
const open = ref(false)
const editing = ref(false)
const search = ref('')
const type = ref<AchievementType | 'all'>('all')
const types = ['activity', 'group', 'personal'] as const
const filters = computed(() => [
    { value: 'all', label: t('profile.all_types') },
    ...types.map(value => ({ value, label: t('profile.types.' + value) })),
])
const form = useForm({ showcase: [] as string[] })
const matches = computed(() => {
    const query = search.value.trim().toLocaleLowerCase(locale.value)
    return Object.entries(props.achievements.catalog).filter(([key, award]) => {
        if (type.value !== 'all' && award.type !== type.value) return false
        return [t('profile.awards.' + key + '.title'), t('profile.awards.' + key + '.goal'), t('profile.types.' + award.type)]
            .some(value => value.toLocaleLowerCase(locale.value).includes(query))
    })
})

function show(edit: boolean) {
    editing.value = edit
    search.value = ''
    type.value = 'all'
    form.showcase = [...props.achievements.showcase]
    form.clearErrors()
    open.value = true
}

function toggle(key: string) {
    if (form.showcase.includes(key)) form.showcase = form.showcase.filter(value => value !== key)
    else if (form.showcase.length < props.achievements.limit) form.showcase.push(key)
}

function save() {
    form.put(route('profile.showcase.update', { user: props.userId }), {
        preserveScroll: true, only: ['achievements'], onSuccess: () => { open.value = false },
    })
}
</script>

<template>
    <section>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <h2 class="text-xl font-semibold tracking-tight text-highlighted">{{ t('profile.achievements') }}</h2>
            <UButton v-if="userId" color="neutral" variant="ghost" size="sm" icon="i-lucide-pencil" :label="t('profile.edit_showcase')" @click="show(true)" />
            <UButton color="neutral" variant="ghost" size="sm" trailing-icon="i-lucide-arrow-right" class="ms-auto" :label="t('profile.view_achievements')" @click="show(false)" />
        </div>
        <p class="mt-1 mb-3 text-xs text-muted">{{ t('profile.sample_progress') }}</p>
        <ul v-if="achievements.showcase.length" class="grid gap-3 md:grid-cols-3">
            <li v-for="key in achievements.showcase" :key="key">
                <ProfileAchievementCard :award-key="key" :award="achievements.catalog[key]" />
            </li>
        </ul>
        <p v-else class="rounded-xl bg-elevation-1 p-4 text-sm text-muted dark:bg-elevation-3">{{ t('profile.empty_showcase') }}</p>

        <UModal v-model:open="open" :title="t(editing ? 'profile.edit_showcase' : 'profile.achievements')"
            :description="editing ? t('profile.pick_showcase', { count: achievements.limit }) : t('profile.sample_progress')"
            :ui="{ content: 'max-w-3xl rounded-2xl', body: 'space-y-4', footer: 'justify-end' }">
            <template #body>
                <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_14rem]">
                    <UInput v-model="search" type="search" icon="i-lucide-search" :aria-label="t('profile.search_achievements')" :placeholder="t('profile.search_achievements')" class="w-full" />
                    <USelect v-model="type" :items="filters" :aria-label="t('profile.achievement_type')" class="w-full" />
                </div>
                <ul v-if="matches.length" class="grid gap-3 sm:grid-cols-2">
                    <li v-for="[key, award] in matches" :key="key" class="relative rounded-xl ring-1 ring-muted"
                        :class="{ 'ring-2 ring-brand-500 dark:ring-brand-300': editing && form.showcase.includes(key) }">
                        <ProfileAchievementCard :award-key="key" :award="award" />
                        <button v-if="editing" type="button" :aria-label="t('profile.awards.' + key + '.title')" :aria-pressed="form.showcase.includes(key)"
                            :disabled="!form.showcase.includes(key) && form.showcase.length >= achievements.limit"
                            class="absolute inset-0 rounded-xl focus-visible:outline-2 focus-visible:outline-brand-400 disabled:cursor-default"
                            @click="toggle(key)">
                            <span aria-hidden="true" class="absolute end-2 top-2 grid size-5 place-items-center rounded-full ring-1"
                                :class="form.showcase.includes(key) ? 'bg-brand-700 text-white ring-transparent dark:bg-brand-300 dark:text-brand-950' : 'bg-elevation-1 ring-muted dark:bg-elevation-4'">
                                <UIcon v-if="form.showcase.includes(key)" name="i-lucide-check" class="size-3.5" />
                            </span>
                        </button>
                    </li>
                </ul>
                <p v-else role="status" class="py-8 text-center text-sm text-muted">{{ t('profile.no_achievements') }}</p>
                <p v-if="form.hasErrors" role="alert" class="text-sm text-error">{{ Object.values(form.errors)[0] }}</p>
            </template>
            <template v-if="editing" #footer>
                <span class="me-auto text-sm text-muted">{{ form.showcase.length }} / {{ achievements.limit }}</span>
                <UButton variant="ghost" color="neutral" :label="t('general.cancel')" @click="open = false" />
                <UButton color="brand" :label="t('general.save')" :loading="form.processing" @click="save" />
            </template>
        </UModal>
    </section>
</template>
