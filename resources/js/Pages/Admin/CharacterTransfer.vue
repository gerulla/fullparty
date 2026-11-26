<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import axios from 'axios'
import { route } from 'ziggy-js'
import AdminPageHeader from '@/components/Admin/AdminPageHeader.vue'
import CharacterTransferLookup from '@/components/Admin/CharacterTransferLookup.vue'
import type { TransferAccount, TransferCharacter } from '@/Types/AdminCharacterTransfer'

const { t, te } = useI18n()
const character = ref<TransferCharacter | null>(null)
const recipient = ref<TransferAccount | null>(null)
const busy = ref(false)
const error = ref('')
const success = ref('')

function selectCharacter(value: TransferCharacter | null) {
    character.value = value
    recipient.value = null
    error.value = ''
    success.value = ''
}

function selectRecipient(value: TransferAccount | null) {
    recipient.value = value
    error.value = ''
    success.value = ''
}

async function transfer() {
    const selected = character.value
    const target = recipient.value
    if (!selected || !target || busy.value || target.id === selected.user?.id) return
    busy.value = true
    error.value = ''
    success.value = ''
    try {
        const { data } = await axios.post<{ user: TransferAccount }>(route('admin.character-transfer.store', { character: selected.id }), {
            expected_owner_id: selected.user?.id ?? null,
            recipient_id: target.id,
        })
        selectCharacter({ ...selected, user: data.user })
        success.value = t('admin.character_transfer.success', { character: selected.name, user: data.user.name })
    } catch (cause) {
        const errors = axios.isAxiosError(cause) ? cause.response?.data?.errors : null
        const code = errors?.transfer?.[0]
        const key = `admin.character_transfer.errors.${code}`
        error.value = code && te(key) ? t(key, { run: errors.activity_id?.[0] }) : errors?.quota?.[0] || t('admin.character_transfer.errors.generic')
        if (code === 'ownership_changed') {
            character.value = null
            recipient.value = null
        }
    } finally {
        busy.value = false
    }
}

</script>

<template>
    <div class="mx-auto max-w-4xl space-y-6">
        <AdminPageHeader :title="t('navigation.sidebar.character_transfer')" :subtitle="t('admin.character_transfer.subtitle')" />
        <section class="admin-panel space-y-4 p-4 sm:p-6">
            <UFormField :label="t('admin.character_transfer.character')">
                <CharacterTransferLookup kind="characters" :model-value="character" :disabled="busy"
                    :placeholder="t('admin.character_transfer.search_character')" @update:model-value="selectCharacter" />
            </UFormField>
            <div v-if="character" class="admin-inset grid gap-5 p-4 sm:grid-cols-2">
                <div class="min-w-0">
                    <UUser :name="character.name" :description="[character.world, character.datacenter].join(' · ')"
                        :avatar="{ src: character.avatar_url || undefined, icon: 'i-lucide-user-round' }" />
                    <p class="mt-1 text-xs text-muted">Lodestone #{{ character.lodestone_id }}</p>
                </div>
                <div class="min-w-0">
                    <p class="mb-1 text-xs text-muted">{{ t('admin.character_transfer.current_owner') }}</p>
                    <UUser v-if="character.user" :name="character.user.name" :description="`${character.user.email} · #${character.user.id}`"
                        :avatar="{ src: character.user.avatar_url || undefined, icon: 'i-lucide-user-round' }" />
                    <p v-else>{{ t('admin.character_transfer.unowned') }}</p>
                </div>
            </div>
        </section>
        <form v-if="character" class="admin-panel space-y-4 p-4 sm:p-6" @submit.prevent="transfer">
            <UFormField :label="t('admin.character_transfer.new_owner')">
                <CharacterTransferLookup :key="character.id" kind="users" :model-value="recipient" :disabled="busy"
                    :exclude-id="character.user?.id" :placeholder="t('admin.character_transfer.search_user')" @update:model-value="selectRecipient" />
            </UFormField>
            <UUser v-if="recipient" :name="recipient.name" :description="`${recipient.email} · #${recipient.id}`"
                :avatar="{ src: recipient.avatar_url || undefined, icon: 'i-lucide-user-round' }" />
            <p class="text-sm text-muted">{{ t('admin.character_transfer.effects') }}</p>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-muted pt-4">
                <p v-if="recipient" class="text-sm font-medium text-highlighted">
                    {{ t('admin.character_transfer.review', { character: character.name, from: character.user?.name || t('admin.character_transfer.unowned'), to: recipient.name }) }}
                </p>
                <UButton class="ms-auto" type="submit" icon="i-lucide-arrow-right-left" :loading="busy"
                    :disabled="!recipient || busy" :label="t('admin.character_transfer.submit')" />
            </div>
        </form>
        <UAlert v-if="error" role="alert" color="error" variant="soft" icon="i-lucide-circle-alert" :title="error" />
        <UAlert v-if="success" role="status" color="success" variant="soft" icon="i-lucide-circle-check" :title="success" />
    </div>
</template>
