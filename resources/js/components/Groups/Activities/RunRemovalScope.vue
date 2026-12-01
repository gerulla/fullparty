<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

defineProps<{ deleting?: boolean }>()
const following = defineModel<boolean>({ required: true })
const { t } = useI18n()
const key = 'groups.activities.repeats.'
const selection = computed({
    get: () => following.value ? 'following' : 'single',
    set: value => { following.value = value === 'following' },
})
const options = computed(() => ['single', 'following'].map(value => ({ value, label: t(key + value) })))
</script>

<template>
    <div class="space-y-2">
        <URadioGroup v-model="selection" :legend="t(key + 'scope')" :items="options" />
        <p v-if="deleting && following" class="text-sm text-muted">{{ t(key + 'delete_help') }}</p>
    </div>
</template>
