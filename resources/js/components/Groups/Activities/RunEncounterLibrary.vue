<script setup lang="ts">
import { computed, toRef } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ActivityTypeOption } from '@/Types/ActivityCore'
import type { RunCreationEditor } from '@/composables/useRunCreation'
import { useRunEncounterSearch } from '@/composables/useRunEncounterSearch'

const props = defineProps<{ activities: ActivityTypeOption[]; difficulties: string[]; groupSlug: string; editor: RunCreationEditor }>()
const { t } = useI18n()
const { query, difficulty, results, loading, failed, hasMore, load } = useRunEncounterSearch(toRef(props, 'groupSlug'), toRef(props, 'activities'))
const options = computed(() => [
    { value: 'all', label: t('groups.activities.create.library.all_difficulties') },
    ...props.difficulties.map(value => ({ value, label: t(`groups.activities.difficulties.${value}`) })),
])
function clearFilters() {
    query.value = ''
    difficulty.value = 'all'
}
</script>

<template>
    <div>
        <div class="mb-5 grid gap-2 sm:flex sm:items-center">
            <UInput v-model="query" type="search" :maxlength="100" :loading="loading" icon="i-lucide-search" size="lg" class="w-full sm:max-w-sm"
                :aria-label="t('runs.search.search_activities')" :placeholder="t('runs.search.search_activities')" :ui="{ base: 'rounded-lg' }" />
            <USelect v-model="difficulty" :items="options" size="lg" class="w-full sm:w-48" :ui="{ base: 'rounded-lg' }"
                :aria-label="t('groups.activities.create.summary.difficulty')" />
        </div>
        <fieldset v-if="results.length" class="m-0 grid min-w-0 gap-2 border-0 p-0 sm:grid-cols-2 sm:gap-4 lg:grid-cols-3">
            <legend class="sr-only">{{ t('groups.activities.create.library.choose') }}</legend>
            <label v-for="activity in results" :key="activity.id"
                class="@container group relative grid min-w-0 grid-cols-1 cursor-pointer items-center overflow-hidden rounded-xl bg-elevation-1 text-left shadow-sm ring-1 ring-default transition-shadow hover:shadow-md has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-4 has-[:focus-visible]:outline-primary sm:block dark:bg-elevation-3"
                :class="editor.selected?.id === activity.id && 'ring-2! ring-primary! [--banner-height:calc(100cqi/2.4)]'">
                <input type="radio" name="encounter" class="sr-only" :checked="editor.selected?.id === activity.id"
                    :value="activity.id" @change="editor.selectActivity(activity)">
                <span class="relative col-start-1 row-start-1 grid place-items-center overflow-hidden bg-elevation-3 max-sm:self-start motion-safe:max-sm:transition-[width,height] motion-safe:max-sm:duration-200 sm:aspect-video sm:w-full dark:bg-elevation-5"
                    :class="editor.selected?.id === activity.id ? 'max-sm:h-(--banner-height) max-sm:w-full' : 'max-sm:h-14 max-sm:w-20'">
                    <UIcon name="i-lucide-swords" class="size-6 text-muted sm:size-9" aria-hidden="true" />
                    <img v-if="activity.banner_image_url || activity.small_image_url" :src="activity.banner_image_url || activity.small_image_url || undefined"
                        alt="" loading="lazy" decoding="async" class="absolute inset-0 size-full object-cover transition-transform duration-200 motion-safe:group-hover:scale-[1.025]">
                </span>
                <span class="relative col-start-1 row-start-1 block py-2 pe-3 text-sm font-semibold leading-snug text-highlighted motion-safe:max-sm:transition-[padding] motion-safe:max-sm:duration-200 sm:px-4 sm:py-3 sm:text-base"
                    :class="editor.selected?.id === activity.id ? 'max-sm:ps-3 max-sm:pt-[calc(var(--banner-height)+0.5rem)]' : 'max-sm:ps-23'">{{ editor.activityName(activity) }}</span>
                <span v-if="editor.selected?.id === activity.id" aria-hidden="true"
                    class="absolute end-2 top-2 grid size-6 place-items-center rounded-full bg-primary text-inverted shadow-md ring-2 ring-elevation-1">
                    <UIcon name="i-lucide-check" class="size-4" />
                </span>
            </label>
        </fieldset>
        <div v-else-if="loading" role="status" class="grid min-h-32 place-items-center text-sm text-muted">{{ t('general.loading') }}</div>
        <div v-else-if="!failed" class="grid justify-items-center gap-3 rounded-xl bg-elevation-1 px-4 py-12 text-muted dark:bg-elevation-3">
            <p role="status">{{ t('runs.search.no_options') }}</p>
            <UButton :label="t('runs.search.clear_all')" color="neutral" variant="subtle" class="rounded-lg" @click="clearFilters" />
        </div>
        <div v-if="failed" role="alert" class="mt-4 flex items-center justify-center gap-3 text-sm text-muted">
            {{ t('runs.search.options_failed') }}
            <UButton :label="t('general.try_again')" color="neutral" variant="subtle" class="rounded-lg" @click="load" />
        </div>
        <div v-else-if="hasMore" class="mt-4 flex justify-center">
            <UButton :label="t('applications.load_more')" :loading="loading" :disabled="loading" color="neutral" variant="subtle" class="rounded-lg" @click="load" />
        </div>
        <p v-if="editor.form.errors.activity_type_id" role="alert" class="mt-2 text-sm text-error">{{ editor.form.errors.activity_type_id }}</p>
    </div>
</template>
