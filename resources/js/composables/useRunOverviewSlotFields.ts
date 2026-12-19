import { usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ActivitySlot, ActivitySlotFieldValue } from '@/Types/ActivityRoster'
import { translateAssignmentLabel, translateCharacterClassName, translatePhantomJobName, translateRaidPositionName } from '@/utils/characterJobTranslations'
import { localizedValue } from '@/utils/localizedValue'

export function useRunOverviewSlotFields(slot: () => ActivitySlot) {
    const { t, locale } = useI18n()
    const page = usePage()

    function translatedValue(source: string | null, fallback: string, meta?: ActivitySlotFieldValue['display_meta']) {
        const name = meta?.name || fallback
        if (source === 'character_classes') return translateCharacterClassName(t, { name, shorthand: meta?.shorthand }, fallback)
        if (source === 'phantom_jobs') return translatePhantomJobName(t, { name }, fallback)
        if (source === 'raid_positions') return translateRaidPositionName(t, { key: meta?.key, name }, fallback)
        return fallback
    }

    const fields = computed(() => slot().field_values.map(field => {
        const fallbackLocale = String(page.props.locale?.fallback ?? 'en')
        const meta = field.display_meta
        const display = field.display_value ?? meta?.label
        const fallback = (typeof display === 'string' ? display : localizedValue(display, locale.value, fallbackLocale))
            || meta?.name || meta?.shorthand || meta?.key || ''
        const source = ['raid_position', 'raid-position'].includes(field.field_key) ? 'raid_positions' : field.source
        const label = localizedValue(field.field_label, locale.value, fallbackLocale)
        return {
            id: field.id,
            key: field.field_key,
            source,
            label: translateAssignmentLabel(t, source, label) || field.field_key,
            value: source === 'raid_positions' && Array.isArray(field.value)
                ? fallback.split(', ').map(name => translatedValue(source, name)).join(', ')
                : translatedValue(source, fallback, meta),
            iconUrl: meta?.transparent_icon_url || meta?.flaticon_url || meta?.icon_url || meta?.black_icon_url || meta?.sprite_url,
        }
    }))

    const visibleFieldEntries = computed(() => fields.value.filter(field =>
        field.value && field.source !== 'character_classes' && field.source !== 'phantom_jobs',
    ).slice(0, 2))
    const iconFieldEntries = computed(() => fields.value.filter(field => field.iconUrl).slice(0, 3))
    const benchApplicationFieldGroups = computed(() => slot().is_bench
        ? slot().application_field_groups.map(group => ({
            question_key: group.question_key,
            items: group.items.flatMap(item => {
                const iconUrl = item.transparent_icon_url || item.flat_icon_url || item.icon_url
                return iconUrl ? [{ iconUrl, label: translatedValue(group.source, item.label) }] : []
            }),
        })).filter(group => group.items.length)
        : [])
    const showsBenchApplicationRows = computed(() => !!slot().assigned_character && benchApplicationFieldGroups.value.length > 0)
    const showsInlineSlotIcons = computed(() => !!slot().assigned_character && !showsBenchApplicationRows.value && iconFieldEntries.value.length > 0)

    return { fields, visibleFieldEntries, iconFieldEntries, benchApplicationFieldGroups, showsBenchApplicationRows, showsInlineSlotIcons }
}
