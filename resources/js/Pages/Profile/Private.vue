<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import V2Layout from '@/Layouts/V2Layout.vue'
import IllustratedEmptyState from '@/components/Shared/IllustratedEmptyState.vue'
import ProfilePreviewControls from '@/components/Profile/ProfilePreviewControls.vue'

defineOptions({ layout: V2Layout })
const { t } = useI18n()
const bouncerImage = '/images/empty-states/private-profile.webp'
</script>

<template>
    <Head :title="t('profile.private.title')" />
    <ProfilePreviewControls private-view />
    <IllustratedEmptyState spacious heading-tag="h1" class="min-h-[60dvh]"
        :title="t('profile.private.title')" :description="t('profile.private.description')"
        :action-label="t('profile.private.home')" :action-to="route('home')">
        <template #illustration>
            <img :src="bouncerImage" alt="" width="512" height="512"
                class="size-44 object-contain sm:size-52" />
        </template>
    </IllustratedEmptyState>
</template>
