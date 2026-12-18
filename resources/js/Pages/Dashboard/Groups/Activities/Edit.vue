<script setup lang="ts">
import RunWizard from '@/components/Groups/Activities/RunWizard.vue'
import type { RunEditPage } from '../../../../Types/RunCreation'

const props = defineProps<RunEditPage>()
</script>

<template>
    <RunWizard :key="activity.id" :page="props" />
</template>
