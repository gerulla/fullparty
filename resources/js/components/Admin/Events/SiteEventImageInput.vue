<script setup lang="ts">
import { useObjectUrl } from '@vueuse/core'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { EventImage } from '@/Types/SiteEvent'

const props = defineProps<{ image: EventImage; url?: string; fixed: boolean }>()
const emit = defineEmits<{ change: [image: EventImage]; remove: [] }>()
const { t } = useI18n()
const input = ref<HTMLInputElement>()
const preview = useObjectUrl(() => props.image.file ?? undefined)
const label = computed(() => props.fixed ? t('site_events.images.' + props.image.key) : t('site_events.image_key'))

function choose(event: Event) {
    const field = event.target as HTMLInputElement
    const file = field.files?.[0]
    if (file) emit('change', { ...props.image, file })
    field.value = ''
}
</script>

<template>
    <div class="admin-inset flex min-w-0 flex-col gap-2.5 p-3">
        <div class="flex min-h-8 items-center justify-between gap-2">
            <span v-if="fixed" class="text-sm font-medium">{{ label }}</span>
            <UInput v-else :model-value="image.key" :aria-label="label" :placeholder="label" :maxlength="64"
                class="min-w-0 flex-1" @update:model-value="emit('change', { ...image, key: String($event) })" />
            <UButton v-if="!fixed || image.file || image.source" :aria-label="t('general.remove') + ' ' + label" size="xs"
                icon="i-lucide-trash-2" color="error" variant="ghost" @click="emit('remove')" />
        </div>
        <input ref="input" type="file" class="hidden" accept="image/png,image/jpeg,image/webp" @change="choose" />
        <button type="button" class="group relative grid h-28 w-full cursor-pointer place-items-center overflow-hidden rounded-lg border border-dashed border-accented bg-default/60 hover:border-primary focus-visible:outline-primary"
            :aria-label="label + ' – ' + t('site_events.choose_image')" @click="input?.click()">
            <img v-if="preview || url" :src="preview || url" alt="" class="absolute size-full object-contain" />
            <span class="flex items-center gap-1.5 px-2 py-1 text-xs font-medium"
                :class="preview || url ? 'absolute bottom-1 right-1 rounded bg-inverted/80 text-inverted' : 'text-muted group-hover:text-primary'">
                <UIcon name="i-lucide-image-plus" class="size-4" />{{ t(preview || url ? 'site_events.replace' : 'site_events.choose_image') }}
            </span>
        </button>
    </div>
</template>
