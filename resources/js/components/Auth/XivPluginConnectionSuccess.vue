<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import { useTimeoutFn } from '@vueuse/core'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'

const props = defineProps<{ preview?: boolean }>()
const { t, locale } = useI18n()
const homeUrl = computed(() => route('dashboard', { locale: locale.value }))
const redirectSeconds = 15
const { stop } = useTimeoutFn(() => router.visit(homeUrl.value, { replace: true }), redirectSeconds * 1000, {
    immediate: !props.preview,
})
</script>

<template>
    <section class="space-y-5 text-center" aria-labelledby="plugin-connected-title">
        <UIcon name="i-lucide-circle-check" class="size-12 text-success" aria-hidden="true" />
        <div class="space-y-2">
            <h2 id="plugin-connected-title" class="text-2xl font-semibold text-highlighted">{{ t('xivplugin.device.approved_title') }}</h2>
            <p class="text-toned">{{ t('xivplugin.device.approved_description') }}</p>
        </div>
        <div class="space-y-2 text-sm">
            <p class="text-muted">{{ t('xivplugin.device.redirect_home', { seconds: redirectSeconds }) }}</p>
            <Link :href="homeUrl" replace class="font-semibold text-primary underline underline-offset-4" @start="stop">
                {{ t('xivplugin.device.go_home') }}
            </Link>
        </div>
    </section>
</template>
