<script setup lang="ts">
import { ref } from 'vue'
import { Head } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import V2Layout from '@/Layouts/V2Layout.vue'
import ReportSubmissionForm from '@/components/Shared/Reports/ReportSubmissionForm.vue'
import type { ReportTarget } from '@/Types/Reports'

defineOptions({ layout: V2Layout })
defineProps<{ target: ReportTarget }>()
const { t } = useI18n()
const submitted = ref(false)
</script>

<template>
    <Head :title="t('reports.title')" />
    <div class="mx-auto w-full max-w-2xl space-y-4 dark:[--ui-primary:var(--color-brand-400)]">
        <UButton :to="route('reports.index')" color="neutral" variant="link" icon="i-lucide-arrow-left" class="px-0" :label="t('reports.mine.title')" />
        <section class="space-y-6 rounded-2xl bg-elevation-1 p-5 shadow-sm ring-1 ring-default sm:p-8 dark:bg-elevation-3">
            <header>
                <h1 class="text-2xl font-semibold tracking-tight text-highlighted">{{ t(submitted ? 'reports.thanks_title' : 'reports.title') }}</h1>
                <p v-if="!submitted" class="mt-2 text-sm/6 text-muted">{{ t('reports.description') }}</p>
            </header>
            <ReportSubmissionForm :key="target.type + ':' + target.id" :target="target" @submitted="submitted = true" />
        </section>
    </div>
</template>
