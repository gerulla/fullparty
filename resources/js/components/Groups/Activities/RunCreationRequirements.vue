<script setup lang="ts">
import { computed, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ActivityMetadataOptions } from '@/Types/ActivityCore'
import type { RunCreationEditor } from '@/composables/useRunCreation'

const props = defineProps<{ editor: RunCreationEditor; options: ActivityMetadataOptions }>()
const { t } = useI18n()
const { form } = props.editor
const styles = computed(() => props.options.runStyles.map(value => ({ value, label: t(`groups.activities.run_styles.${value}`) })))
const intensities = computed(() => props.options.intensities.map(value => ({ value, label: t(`groups.activities.intensities.${value}`) })))
const field = (name: string) => t(`groups.activities.create.fields.${name}.label`)
const itemLevelId = useId()
const row = 'grid grid-cols-[minmax(0,1fr)_minmax(7rem,40%)] items-center gap-3 py-4 sm:grid-cols-[minmax(0,1fr)_13rem] sm:gap-6'
const rowUi = {
    root: row, wrapper: 'min-w-0', container: 'mt-0 w-full min-w-0 justify-self-stretch', label: 'font-semibold text-highlighted',
}
const selectUi = {
    base: 'min-h-10 w-full rounded-lg bg-elevation-2 ps-3 pe-9 text-start shadow-sm dark:bg-elevation-4',
    content: 'rounded-xl', item: 'rounded-md',
}
</script>

<template>
    <section class="rounded-2xl bg-elevation-1 p-4 shadow-sm sm:p-6 dark:bg-elevation-3">
        <h2 class="text-lg font-semibold">{{ t('groups.activities.create.steps.requirements.title') }}</h2>
        <div class="mt-1 divide-y divide-default">
            <UFormField orientation="horizontal" :ui="rowUi" :label="field('run_style')" :description="t('groups.activities.create.choices.style_help')" :error="form.errors.run_style">
                <USelect v-model="form.run_style" :items="styles" size="lg" :ui="selectUi" />
            </UFormField>
            <UFormField orientation="horizontal" :ui="rowUi" :label="field('intensity')" :description="t('groups.activities.create.choices.intensity_help')" :error="form.errors.intensity">
                <USelect v-model="form.intensity" :items="intensities" size="lg" :ui="selectUi" />
            </UFormField>
            <div :class="row">
                <div class="min-w-0 text-sm">
                    <label :for="itemLevelId" class="font-semibold text-highlighted">{{ t('groups.activities.create.fields.min_item_level.enabled_label') }}</label>
                    <p :id="itemLevelId + '-help'" class="text-muted">{{ t('groups.activities.create.fields.min_item_level.enabled_help') }}</p>
                </div>
                <div class="flex min-w-0 items-center justify-end gap-2 sm:gap-3">
                    <UInput v-if="editor.itemLevelEnabled" type="number" :model-value="form.min_item_level ?? ''" :min="1" :max="9999" step="1"
                        :aria-label="field('min_item_level')" :aria-invalid="!!form.errors.min_item_level" :aria-describedby="form.errors.min_item_level ? itemLevelId + '-error' : undefined"
                        size="lg" required class="min-w-0 flex-1" :ui="{ base: 'min-h-10 rounded-lg bg-elevation-2 dark:bg-elevation-4' }" @update:model-value="editor.setItemLevel" />
                    <USwitch :id="itemLevelId" class="shrink-0" :aria-describedby="itemLevelId + '-help'"
                        :model-value="editor.itemLevelEnabled" @update:model-value="editor.toggleItemLevel" />
                </div>
                <p v-if="form.errors.min_item_level" :id="itemLevelId + '-error'" role="alert" class="col-span-full text-sm text-error">{{ form.errors.min_item_level }}</p>
            </div>
            <UFormField orientation="horizontal" :ui="{ ...rowUi, root: [rowUi.root, 'pb-0'], container: 'mt-0 justify-self-end' }"
                :label="field('beginner_friendly')" :description="t('groups.activities.create.fields.beginner_friendly.help')">
                <USwitch v-model="form.beginner_friendly" />
            </UFormField>
        </div>
    </section>
</template>
