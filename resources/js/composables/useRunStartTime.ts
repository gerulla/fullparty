import { computed, ref, watch, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDateTimeFormat } from '@/composables/useDateTimeFormat'
import { createDateTimeFormatter } from '@/utils/dateTimeFormat'

/** Run endpoints accept UTC to the minute, while the inputs follow the site's LT/ST preference. */
export function useRunStartTime(utcMinute: Ref<string | null>) {
    const { locale, t } = useI18n()
    const { displayTimeZone, displayTimeZoneLabel, toDateTimeInput, fromDateTimeInput } = useDateTimeFormat()
    const savedInstant = computed(() => utcMinute.value ? utcMinute.value + ':00Z' : null)
    const invalidLocalTime = ref('')
    const startInput = computed(() => invalidLocalTime.value || toDateTimeInput(savedInstant.value))
    const startInstant = computed(() => invalidLocalTime.value ? null : savedInstant.value)
    const timeHint = computed(() => {
        if (!startInstant.value) return ''
        const instant = new Date(startInstant.value)
        const offset = createDateTimeFormatter('en', { timeZone: displayTimeZone.value, timeZoneName: 'shortOffset' })
            .formatToParts(instant).find(part => part.type === 'timeZoneName')?.value.replace('GMT', 'UTC')
        const utc = createDateTimeFormatter(locale.value, {
            timeZone: 'UTC', dateStyle: 'medium', timeStyle: 'short', hourCycle: 'h23',
        }).format(instant)
        return t('groups.activities.create.fields.start_time.hint', { zone: displayTimeZoneLabel.value, offset, utc })
    })

    function setStartInput(input: string) {
        const instant = fromDateTimeInput(input, savedInstant.value)
        invalidLocalTime.value = instant ? '' : input
        if (instant) utcMinute.value = instant.toISOString().slice(0, 16)
    }

    watch(displayTimeZone, () => { invalidLocalTime.value = '' })
    return { startInput, startInstant, invalidLocalTime, setStartInput, timeHint, displayTimeZone, displayTimeZoneLabel }
}
