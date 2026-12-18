<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { IntegrationScope } from '@/Types/GroupIntegration'

const scopes = defineModel<IntegrationScope[]>({ required: true })
const { t } = useI18n()
const options: IntegrationScope[] = ['group:read', 'runs:read', 'applications:read', 'resources:read', 'members:read', 'discord:read']
const descriptions: Partial<Record<IntegrationScope, string>> = {
    'resources:read': 'group_api_settings.resources_help',
    'discord:read': 'group_api_settings.discord_help',
}
function toggle(scope: IntegrationScope, checked: boolean) {
    if (checked) scopes.value = [...new Set([...scopes.value, scope])]
    else scopes.value = scopes.value.filter(item => item !== scope && !(scope === 'members:read' && item === 'discord:read'))
}
</script>

<template>
    <fieldset class="space-y-3">
        <legend class="text-sm font-semibold text-highlighted">{{ t('group_api_settings.permissions') }}</legend>
        <template v-for="scope in options" :key="scope">
            <UCheckbox v-if="scope !== 'discord:read' || scopes.includes('members:read')"
                :model-value="scopes.includes(scope)" @update:model-value="toggle(scope, $event === true)"
                :class="{ 'ms-6 border-s-2 border-default ps-3': scope === 'discord:read' }"
                :label="t('group_api_settings.scopes.' + scope.split(':')[0])"
                :description="descriptions[scope] && t(descriptions[scope]!)" />
        </template>
    </fieldset>
</template>
