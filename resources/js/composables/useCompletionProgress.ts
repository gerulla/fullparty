import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ActivityProgressPoint } from '@/Types/ActivityCore'
import type { ActivityProgressMilestone, CompletionMilestoneInput, CompletionProgressRow, CompletionReportPreview } from '@/Types/ActivityManagement'
import { localizedValue } from '@/utils/localizedValue'

type EntryMode = 'manual' | 'fflogs'
type ResultDraft = { point: string, values: Record<string, CompletionMilestoneInput> }
const newDraft = (): ResultDraft => ({ point: '', values: {} })
const resultInput = (milestone?: Pick<ActivityProgressMilestone, 'kills' | 'best_progress_percent'>): CompletionMilestoneInput => ({
    kills: String(milestone?.kills ?? 0),
    best_progress_percent: String(milestone?.best_progress_percent ?? 0),
})
const copy = 'groups.activities.management.complete_activity_modal.errors.'

export function useCompletionProgress(
    points: () => ActivityProgressPoint[], milestones: () => ActivityProgressMilestone[], mode: () => EntryMode,
) {
    const { t, locale } = useI18n()
    const drafts = reactive({ manual: newDraft(), fflogs: newDraft() })
    const draft = computed(() => drafts[mode()])
    const manualEdits = new Map<string, CompletionMilestoneInput>()
    const errors = ref<Record<string, string>>({})
    watch(mode, () => { errors.value = {} })
    const rows = computed<CompletionProgressRow[]>(() => {
        const encounters = new Set(milestones().map(m => m.milestone_key))
        const pointKeys = new Set(points().map(p => p.key))
        return [
            ...points().map(p => ({
                key: p.key, label: localizedValue(p.label, locale.value) || p.key, bannerUrl: p.banner_image_url,
                isPoint: true, isCheckpoint: !encounters.has(p.key),
            })),
            ...milestones().filter(m => !pointKeys.has(m.milestone_key)).map(m => ({
                key: m.milestone_key, label: localizedValue(m.milestone_label, locale.value) || m.milestone_key,
                isPoint: !pointKeys.size, isCheckpoint: false,
            })),
        ]
    })

    function seedMissing() {
        const saved = new Map(milestones().map(m => [m.milestone_key, m]))
        for (const row of rows.value) {
            for (const target of Object.values(drafts)) {
                target.values[row.key] ??= resultInput(saved.get(row.key))
            }
        }
    }

    function reset() {
        drafts.manual = newDraft()
        drafts.fflogs = newDraft()
        manualEdits.clear()
        errors.value = {}
        seedMissing()
    }

    function selectPoint(key: string) {
        const index = rows.value.findIndex(row => row.isPoint && row.key === key)
        if (index < 0) return
        const previous = rows.value.findIndex(row => row.key === draft.value.point)
        draft.value.point = key
        if (mode() !== 'manual') return
        const saved = new Map(milestones().map(m => [m.milestone_key, m]))
        for (const [i, row] of rows.value.entries()) {
            const existing = saved.get(row.key)
            if (!row.isPoint || (i < previous && i < index)) continue
            // Remember manual edits for reselection, but record zero for unreached encounters.
            const remembered = manualEdits.get(row.key) ?? resultInput(existing)
            if (i > index) draft.value.values[row.key] = resultInput()
            else if (i === index) draft.value.values[row.key] = { ...remembered }
            else draft.value.values[row.key] = {
                kills: /^\d+$/.test(remembered.kills) && Number(remembered.kills) > 0 ? remembered.kills : '1',
                best_progress_percent: '100',
            }
            delete errors.value[row.key + '.kills']
            delete errors.value[row.key + '.best_progress_percent']
        }
    }

    function update(key: string, field: keyof CompletionMilestoneInput, value: string) {
        const result = draft.value.values[key] ??= resultInput()
        if (field === 'kills') {
            if (/^\d+$/.test(value) && Number(value) > 0) {
                result.best_progress_percent = '100'
                delete errors.value[key + '.best_progress_percent']
            } else if (Number(result.kills) > 0 && /^0*$/.test(value) && Number(result.best_progress_percent) === 100) {
                result.best_progress_percent = '0'
            }
        }
        result[field] = value
        if (mode() === 'manual') manualEdits.set(key, { ...result })
        delete errors.value[key + '.' + field]
    }

    function applyReport(preview: CompletionReportPreview) {
        errors.value = {}
        drafts.fflogs = newDraft()
        seedMissing()
        drafts.fflogs.point = preview.suggested_furthest_progress_key ?? ''
        for (const m of preview.milestones ?? []) {
            drafts.fflogs.values[m.milestone_key] = resultInput(m)
        }
    }

    function validate() {
        const messages: Record<string, string> = {}
        for (const { key } of rows.value) {
            const result = draft.value.values[key]
            const kills = result?.kills.trim()
            const percent = result?.best_progress_percent.trim()
            if (kills && !/^\d+$/.test(kills)) messages[key + '.kills'] = t(copy + 'kills_integer')
            if (percent && !/^(?:\d+(?:\.\d+)?|\.\d+)$/.test(percent)) messages[key + '.best_progress_percent'] = t(copy + 'percent_numeric')
            else if (percent && Number(percent) > 100) messages[key + '.best_progress_percent'] = t(copy + 'percent_range')
        }
        errors.value = messages
        return !Object.keys(messages).length
    }

    const summary = computed(() => rows.value.map(({ key, label, isCheckpoint }) => {
        const result = draft.value.values[key]
        return {
            key, label, isCheckpoint,
            kills: Number(result?.kills ?? 0), bestProgressPercent: Number(result?.best_progress_percent ?? 0),
        }
    }))
    const missingFields = computed(() => !draft.value.point && rows.value.some(row => row.isPoint))

    return { draft, rows, summary, errors, missingFields, reset, seedMissing, selectPoint, update, applyReport, validate }
}
