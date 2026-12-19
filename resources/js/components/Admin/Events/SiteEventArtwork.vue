<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import SiteEventImageInput from './SiteEventImageInput.vue'
import type { EventImage } from '@/Types/SiteEvent'

const props = defineProps<{ fixedKeys: string[]; urls?: Record<string, string> }>()
const rows = defineModel<EventImage[]>({ required: true })
const { t } = useI18n()

function update(index: number, image: EventImage) {
    rows.value = rows.value.map((row, i) => i === index ? image : row)
}
function remove(index: number) {
    if (index < props.fixedKeys.length) update(index, { key: props.fixedKeys[index], source: null, file: null })
    else rows.value = rows.value.filter((_, i) => i !== index)
}
</script>

<template>
    <section class="admin-panel space-y-4 p-4 sm:p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold">{{ t('site_events.artwork') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ t('site_events.image_help') }}</p>
            </div>
            <UButton icon="i-lucide-plus" variant="outline" :label="t('site_events.add_image')" :disabled="rows.length >= 20"
                @click="rows = [...rows, { key: '', source: null, file: null }]" />
        </div>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <SiteEventImageInput v-for="(row, index) in rows" :key="index" :image="row" :fixed="index < fixedKeys.length"
                :url="row.source ? urls?.[row.source] : undefined" @change="update(index, $event)" @remove="remove(index)" />
        </div>
        <p v-if="rows.length > fixedKeys.length" class="text-sm text-muted">{{ t('site_events.key_help') }}</p>
    </section>
</template>
