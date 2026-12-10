<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import MemberIntegrationChoices from '@/components/Groups/Integrations/MemberIntegrationChoices.vue'
import type { IntegrationChoice } from '@/Types/GroupIntegration'

defineProps<{ group: { name: string; slug: string }; choices: IntegrationChoice[] }>()
const { t } = useI18n()
</script>

<template>
    <section class="mx-auto w-full max-w-3xl space-y-4">
        <h2 class="text-xl font-semibold text-highlighted">{{ t('groups.settings.navigation.categories.sharing') }}</h2>
        <MemberIntegrationChoices :key="group.slug" :group="group" :initial="choices" />
    </section>
</template>
