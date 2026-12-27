<script setup lang="ts">
import { useId } from 'vue'

defineProps<{
    title: string
    options: { value: string; label: string; description: string; icon: string; disabled?: boolean }[]
    error?: string
}>()
const model = defineModel<string>({ required: true })
const name = useId()
</script>

<template>
    <div class="rounded-2xl bg-elevation-1 p-4 shadow-sm sm:p-6 dark:bg-elevation-3">
        <fieldset :aria-describedby="error ? name + '-error' : undefined">
            <legend class="mb-3 text-base font-semibold text-highlighted">{{ title }}</legend>
            <div class="grid gap-3 sm:grid-cols-2" :class="{ 'xl:grid-cols-3': options.length === 3 }">
                <label v-for="option in options" :key="option.value"
                    class="relative flex items-center gap-3 rounded-xl border p-4 pe-10 transition-colors has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-primary"
                    :class="option.disabled ? 'cursor-not-allowed border-default opacity-60' : model === option.value ? 'cursor-pointer border-primary bg-primary/8' : 'cursor-pointer border-default hover:bg-elevated'">
                    <input v-model="model" type="radio" :name="name" :value="option.value" :disabled="option.disabled" class="sr-only"
                        :aria-labelledby="name + option.value" :aria-describedby="name + option.value + '-detail'" />
                    <UIcon :name="option.icon" aria-hidden="true" class="size-6 shrink-0" :class="model === option.value ? 'text-primary' : 'text-muted'" />
                    <span class="min-w-0">
                        <span :id="name + option.value" class="block text-sm font-semibold text-highlighted">{{ option.label }}</span>
                        <span :id="name + option.value + '-detail'" class="mt-1 block text-sm leading-snug text-muted">{{ option.description }}</span>
                    </span>
                    <UIcon v-if="option.disabled" name="i-lucide-lock-keyhole" aria-hidden="true" class="absolute end-3 top-3 size-4 text-muted" />
                    <span v-else aria-hidden="true" class="absolute end-3 top-3 grid size-4 place-items-center rounded-full"
                        :class="model === option.value ? 'bg-primary text-inverted' : 'border border-accented'">
                        <UIcon v-if="model === option.value" name="i-lucide-check" class="size-3" />
                    </span>
                </label>
            </div>
            <p v-if="error" :id="name + '-error'" role="alert" class="mt-2 text-sm text-error">{{ error }}</p>
        </fieldset>
        <slot />
    </div>
</template>
