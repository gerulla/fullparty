<script setup lang="ts">
import { computed, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import type { RunCreationEditor } from '@/composables/useRunCreation'
import type { RunJoiningInstructions } from '@/Types/RunJoiningInstructions'
import { emptyJoiningInstructions, validJoiningInvite } from '@/utils/runJoiningInstructions'

const props = defineProps<{ editor: RunCreationEditor; groupInvite: string | null; canSaveDefaults: boolean }>()
const { t } = useI18n()
const key = 'groups.activities.joining.'
const form = props.editor.form
const id = useId()
const inviteTouched = ref(false)
const settings = computed(() => form.joining_instructions ?? emptyJoiningInstructions())
const presets = [null, 0, 15, 30]
const custom = ref(!presets.includes(settings.value.gather_minutes))
const voiceModes = computed(() => (['listen', 'mic'] as const).map(value => ({ value, label: t(key + value) })))
const fieldUi = { base: 'min-h-11 rounded-lg' }
const card = 'space-y-4 rounded-2xl bg-elevation-1 p-4 shadow-sm sm:p-6 dark:bg-elevation-3'
function change(values: Partial<RunJoiningInstructions>) {
    form.joining_instructions = { ...settings.value, ...values }
}
function setGather(value: number | null | 'custom') {
    custom.value = value === 'custom'
    change({ gather_minutes: value === 'custom' ? 45 : value })
}
</script>

<template>
    <div class="space-y-4">
        <section :class="card">
            <h2 class="flex items-center gap-2 font-semibold text-highlighted">
                <UIcon name="i-lucide-headphones" class="size-5 text-muted" />{{ t(key + 'comms') }}
            </h2>
            <p class="text-sm text-muted">{{ t(key + 'visibility') }}</p>
            <div class="flex items-center justify-between gap-4 border-t border-default pt-4">
                <label :for="id + '-discord'" class="font-medium">{{ t(key + 'require_discord') }}</label>
                <USwitch :id="id + '-discord'" :model-value="settings.discord_required"
                    @update:model-value="enabled => change({ discord_required: enabled, invite_url: enabled ? groupInvite : null })" />
            </div>
            <UFormField v-if="settings.discord_required" :label="t(key + 'invite')" :help="t(key + 'invite_help')" required
                :error="form.errors['joining_instructions.invite_url'] || (inviteTouched && settings.invite_url && !validJoiningInvite(settings.invite_url) ? t('groups.index.create_modal.validation.invalid_discord_invite') : undefined)">
                <UInput :model-value="settings.invite_url ?? ''" type="url" required size="lg" class="w-full" :ui="fieldUi"
                    placeholder="https://discord.gg/…" maxlength="500" @blur="inviteTouched = true" @update:model-value="value => change({ invite_url: String(value) })" />
            </UFormField>
            <div class="flex items-center justify-between gap-4 border-t border-default pt-4">
                <label :for="id + '-voice'" class="font-medium">{{ t(key + 'require_voice') }}</label>
                <USwitch :id="id + '-voice'" :model-value="settings.voice !== 'none'"
                    @update:model-value="enabled => change({ voice: enabled ? 'listen' : 'none', channel: null })" />
            </div>
            <div v-if="settings.voice !== 'none'" class="grid gap-4 sm:grid-cols-2">
                <UFormField :label="t(key + 'channel')" required :error="form.errors['joining_instructions.channel']">
                    <UInput :model-value="settings.channel ?? ''" required size="lg" maxlength="100" class="w-full" :ui="fieldUi"
                        @update:model-value="value => change({ channel: String(value) })" />
                </UFormField>
                <UFormField :label="t(key + 'voice')">
                    <USelect :model-value="settings.voice" :items="voiceModes" size="lg" class="w-full" :ui="fieldUi"
                        @update:model-value="value => change({ voice: value })" />
                </UFormField>
            </div>
        </section>
        <section :class="card">
            <fieldset>
                <legend class="mb-3 font-semibold text-highlighted">{{ t(key + 'gather') }}</legend>
                <div class="flex flex-wrap gap-2">
                    <UButton v-for="minutes in presets" :key="String(minutes)" color="neutral" size="lg"
                        :variant="!custom && settings.gather_minutes === minutes ? 'subtle' : 'outline'"
                        :class="['min-h-11 rounded-lg', !custom && settings.gather_minutes === minutes && 'ring-2 ring-primary']"
                        :aria-pressed="!custom && settings.gather_minutes === minutes" @click="setGather(minutes)">
                        {{ minutes === null ? t(key + 'unset') : minutes === 0 ? t(key + 'at_start') : t(key + 'early', { count: minutes }) }}
                    </UButton>
                    <UButton color="neutral" size="lg" :variant="custom ? 'subtle' : 'outline'" :class="['min-h-11 rounded-lg', custom && 'ring-2 ring-primary']"
                        :aria-pressed="custom" @click="!custom && setGather('custom')">{{ t(key + 'custom') }}</UButton>
                </div>
            </fieldset>
            <UFormField v-if="custom" :label="t(key + 'minutes')" :error="form.errors['joining_instructions.gather_minutes']">
                <UInput type="number" :model-value="settings.gather_minutes ?? ''" min="0" max="1440" step="1" size="lg" class="w-full sm:max-w-48" :ui="fieldUi"
                    @update:model-value="value => change({ gather_minutes: value === '' ? null : Number(value) })" />
            </UFormField>
            <UFormField :label="t(key + 'extra')" :description="t(key + 'extra_help')" :error="form.errors['joining_instructions.extra_steps']">
                <UTextarea :model-value="settings.extra_steps ?? ''" :rows="3" maxlength="2000" autoresize size="lg" class="w-full" :ui="{ base: 'rounded-lg' }"
                    @update:model-value="value => change({ extra_steps: value || null })" />
            </UFormField>
        </section>
        <UCheckbox v-if="canSaveDefaults" v-model="form.save_joining_defaults" class="px-1" :label="t(key + 'save_defaults')" :description="t(key + 'defaults_help')" />
    </div>
</template>
