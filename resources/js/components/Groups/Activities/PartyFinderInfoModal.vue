<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ActivityPartyFinderInfo, PartyFinderCharacter } from '@/Types/ActivityManagement'
import PartyFinderCharacterPicker from './PartyFinderCharacterPicker.vue'

const props = defineProps<{
    open: boolean
    groupSlug: string
    activityId: number
    info: ActivityPartyFinderInfo | null
    pending: boolean
    errors: Record<string, string[]>
}>()
const emit = defineEmits<{
    'update:open': [value: boolean]
    submit: [value: { character_name: string; world: string; password: string }]
}>()

const { t } = useI18n()
const formId = useId()
const character = ref<PartyFinderCharacter | null>(null)
const manual = ref(false)
const name = ref('')
const world = ref('')
const digits = ref<number[]>([])
const pin = computed(() => digits.value.join(''))
const listing = computed(() => manual.value ? { character_name: name.value.trim(), world: world.value.trim() } : character.value)
const validPin = (value: string) => /^[0-9]{4}$/.test(value)
const canSend = computed(() => listing.value?.character_name && listing.value.world && validPin(pin.value) && !props.pending)

watch(() => props.open, open => {
    if (!open) return
    const saved = props.info
    character.value = saved ? { character_name: saved.character_name, world: saved.world } : null
    name.value = saved?.character_name ?? ''
    world.value = saved?.world ?? ''
    digits.value = saved && validPin(saved.password) ? saved.password.split('').map(Number) : []
    manual.value = false
}, { immediate: true })

function toggleManual() {
    if (!manual.value && character.value) {
        name.value = character.value.character_name
        world.value = character.value.world
    }
    manual.value = !manual.value
}

function submit() {
    if (canSend.value && listing.value) {
        emit('submit', { character_name: listing.value.character_name, world: listing.value.world, password: pin.value })
    }
}
</script>

<template>
    <UModal :open="open" :title="t('party_finder.publish.title')" :description="t('party_finder.publish.description')"
        :ui="{ content: 'max-w-lg rounded-2xl dark:[--ui-primary:var(--color-brand-400)]', footer: 'justify-end' }"
        @update:open="emit('update:open', $event)">
        <template #body>
            <form :id="formId" class="space-y-6" @submit.prevent="submit">
                <UFormField :label="t('party_finder.picker.character')" required
                    :error="!manual && (errors.character_name?.[0] || errors.world?.[0])">
                    <template #hint>
                        <UButton type="button" variant="link" color="neutral" size="sm" class="p-0"
                            :disabled="pending" :label="t(manual ? 'party_finder.picker.choose' : 'party_finder.picker.manual')"
                            @click="toggleManual" />
                    </template>
                    <PartyFinderCharacterPicker v-if="open && !manual" v-model="character" :group-slug="groupSlug"
                        :activity-id="activityId" :disabled="pending" />
                    <div v-else-if="manual" class="grid gap-3 sm:grid-cols-2">
                        <UFormField :label="t('party_finder.fields.character_name')" :error="errors.character_name?.[0]">
                            <UInput v-model="name" class="w-full" icon="i-lucide-user-round" maxlength="64"
                                :disabled="pending" autocomplete="off" :ui="{ base: 'rounded-lg' }" />
                        </UFormField>
                        <UFormField :label="t('party_finder.fields.world')" :error="errors.world?.[0]">
                            <UInput v-model="world" class="w-full" icon="i-lucide-globe" maxlength="64"
                                :disabled="pending" autocomplete="off" :ui="{ base: 'rounded-lg' }" />
                        </UFormField>
                    </div>
                </UFormField>

                <UFormField name="password" :label="t('party_finder.fields.pin')" required :error="errors.password?.[0]"
                    :description="t(info && !validPin(info.password) ? 'party_finder.fields.replace_pin' : 'party_finder.fields.pin_help')">
                    <UPinInput v-model="digits" type="number" :length="4" placeholder="·" size="xl" :disabled="pending"
                        :ui="{ root: 'mt-1 gap-2', base: 'size-11 rounded-lg text-lg font-semibold tabular-nums sm:size-12' }" />
                </UFormField>
            </form>
        </template>
        <template #footer>
            <UButton color="neutral" variant="outline" class="rounded-lg" :label="t('general.cancel')"
                :disabled="pending" @click="emit('update:open', false)" />
            <UButton type="submit" :form="formId" class="rounded-lg" icon="i-lucide-send"
                :label="t('party_finder.publish.action')" :loading="pending" :disabled="!canSend" />
        </template>
    </UModal>
</template>
