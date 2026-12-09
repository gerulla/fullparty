<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import RosterOperationRow from './RosterOperationRow.vue'

defineProps<{ canInvite: boolean }>()
defineEmits<{ exportRoster: []; invite: [] }>()
const { t } = useI18n()
</script>

<template>
    <section class="rounded-2xl bg-primary/5 p-4 ring-1 ring-inset ring-primary/25 sm:p-5">
        <h2 class="mb-3 flex items-center gap-2 text-lg font-semibold tracking-tight text-highlighted">
            <UIcon name="i-lucide-flag" class="size-5 text-primary" />{{ t('run_operations.post_run') }}
        </h2>
        <div class="divide-y divide-default rounded-xl bg-default px-2">
            <RosterOperationRow v-if="canInvite" icon="i-lucide-user-round-plus" :label="t('run_operations.invite')"
                :description="t('run_operations.invite_help')" @click="$emit('invite')" />
            <RosterOperationRow icon="i-lucide-download" :label="t('groups.activities.management.overview.export_csv')"
                :description="t('groups.activities.management.operations.export')" @click="$emit('exportRoster')" />
        </div>
    </section>
</template>
