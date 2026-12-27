<script setup lang="ts">
import { nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps<{ label: string; disabled?: boolean; folder?: boolean; initiallyEditing?: boolean }>()
const emit = defineEmits<{ rename: [label: string] }>()
const { t } = useI18n()
const k = 'groups.index.content.forked_tower_blood.compositions.editor.'
const draft = ref<string | null>(null)
const input = ref<{ inputRef: HTMLInputElement }>()
const button = ref<HTMLButtonElement>()

onMounted(() => {
    if (props.initiallyEditing && !props.disabled) void edit()
})

async function edit() {
    draft.value = props.label
    await nextTick()
    input.value?.inputRef.focus()
    input.value?.inputRef.select()
}

function commit() {
    const label = draft.value?.trim()
    draft.value = null
    if (!props.disabled && label && label !== props.label) emit('rename', label)
}

function keydown(event: KeyboardEvent) {
    if (event.isComposing || (event.key !== 'Enter' && event.key !== 'Escape')) return
    event.preventDefault()
    event.stopPropagation()
    if (event.key === 'Enter') commit()
    else draft.value = null
    void nextTick(() => button.value?.focus({ preventScroll: true }))
}
</script>

<template>
    <UInput v-if="draft !== null" ref="input" v-model="draft" :maxlength="120" :disabled="disabled"
        :aria-label="t(k + (folder ? 'folders.name' : 'fields.rule_label'))" size="sm" class="relative w-full min-w-0"
        :ui="{ base: 'rounded-md' }" @blur="commit" @keydown="keydown" />
    <button v-else ref="button" type="button" :disabled="disabled" :title="label"
        :aria-label="t(k + (folder ? 'folders.rename' : 'inbox.rename_rule'), { name: label })"
        class="relative flex min-h-8 min-w-0 max-w-full items-center gap-1.5 rounded text-start font-semibold text-highlighted enabled:hover:text-primary focus-visible:outline-2 focus-visible:outline-primary"
        @click="edit">
        <span class="min-w-0 break-words">{{ label }}</span>
        <UIcon name="i-lucide-pencil" class="size-3.5 shrink-0 text-muted" aria-hidden="true" />
    </button>
</template>
