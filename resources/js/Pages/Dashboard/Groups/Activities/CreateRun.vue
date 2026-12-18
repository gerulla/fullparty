<script setup lang="ts">
import RunWizard from '@/components/Groups/Activities/RunWizard.vue'
import type { RunCreationPage } from '../../../../Types/RunCreation'

const props = defineProps<RunCreationPage>()
</script>

<template>
    <RunWizard :page="props" />
</template>
