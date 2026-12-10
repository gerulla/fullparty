<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import Fuse from 'fuse.js'

const props = defineProps<{ options: string[]; disabled: boolean; error?: string }>()
const squad = defineModel<string | null>({ required: true })
const { t } = useI18n()
const open = ref(false)
const search = ref('')
const name = computed(() => search.value.normalize('NFC').trim().replace(/\s+/gu, ' '))
const names = computed(() => [...new Set([...props.options, ...(squad.value ? [squad.value] : [])])])
const index = computed(() => new Fuse(names.value, { threshold: 0.35, ignoreLocation: true }))
const matches = computed(() => {
    const term = name.value.toLowerCase()
    if (!term) return names.value
    if (term.length < 3) return names.value.filter(option => option.toLowerCase().includes(term))
    return index.value.search(name.value).map(match => match.item)
})
const canCreate = computed(() => name.value.length > 0
    && !names.value.some(option => option.toLowerCase() === name.value.toLowerCase()))

function createSquad() {
    if (!canCreate.value) return
    squad.value = name.value
    open.value = false
    search.value = ''
}
</script>

<template>
    <UFormField :label="t('groups.activities.application.form.squad_label')"
        :description="t('groups.activities.application.form.squad_description')" :error="error">
        <div class="flex items-center gap-2">
            <USelectMenu v-model.nullable="squad" v-model:open="open" v-model:search-term="search"
                :items="matches" ignore-filter :create-item="canCreate && 'always'" :disabled="disabled"
                :aria-label="t('groups.activities.application.form.squad_label')"
                :placeholder="t('groups.activities.application.form.squad_placeholder')"
                :search-input="{ maxlength: 64, placeholder: t('groups.activities.application.form.squad_search') }"
                icon="i-lucide-users" size="lg" class="min-w-0 flex-1 rounded-lg"
                :ui="{ content: 'rounded-xl', item: 'rounded-lg' }" @create="createSquad">
                <template #create-item-label>
                    <span class="flex items-center gap-2">
                        <UIcon name="i-lucide-plus" class="size-4 shrink-0" />
                        {{ t('groups.activities.application.form.squad_create', { name }) }}
                    </span>
                </template>
                <template #empty>{{ t('groups.activities.application.form.squad_empty') }}</template>
            </USelectMenu>
            <UButton v-if="squad" type="button" color="neutral" variant="ghost" icon="i-lucide-x"
                :aria-label="t('groups.activities.application.form.squad_clear')"
                :title="t('groups.activities.application.form.squad_clear')" :disabled="disabled" @click="squad = null" />
        </div>
    </UFormField>
</template>
