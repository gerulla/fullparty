import { computed, nextTick, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { PhantomCompositionRulePlaceholder, PhantomRuleLayout, PhantomRuleSection } from '@/Types/PhantomComposition'

// Section zero is always the ungrouped list. Only IDs move, never the roster rules.
export function usePhantomRuleFolders(rules: () => PhantomCompositionRulePlaceholder[], disabled: () => boolean) {
    const { t } = useI18n()
    const k = 'groups.index.content.forked_tower_blood.compositions.editor.folders.'
    const groups = ref<Array<{ id: number; name: string; ids: number[]; collapsed: boolean }>>([])
    const newFolder = ref<number | null>(null)
    const drag = ref<{ kind: 'rule' | 'folder'; id: number } | null>(null)
    const target = ref<{ section: number; rule?: number; after: boolean } | null>(null)
    let nextId = 1

    const sections = computed<PhantomRuleSection[]>(() => {
        const byId = new Map(rules().map(rule => [rule.id, rule]))
        return groups.value.map(group => ({
            id: group.id,
            name: group.id ? group.name : t(k + 'ungrouped'),
            rules: group.ids.map(id => byId.get(id)!),
            collapsed: group.collapsed,
        }))
    })
    const orderedRules = computed(() => sections.value.flatMap(section => section.rules))
    const hasFolders = computed(() => groups.value.length > 1)
    const groupFor = (id: number) => groups.value.find(group => group.id === id)!
    const location = (ruleId: number) => groups.value.find(group => group.ids.includes(ruleId))

    function reset(layout: PhantomRuleLayout | null) {
        clearDrag()
        nextId = 1
        const remaining = new Set(rules().map(rule => rule.id))
        const take = (ids: number[]) => ids.filter(id => remaining.delete(id))
        const folders = (layout?.folders ?? []).map(folder => ({
            id: nextId++, name: folder.name, ids: take(folder.rules), collapsed: false,
        }))
        const ungrouped = take(layout?.ungrouped ?? [])
        groups.value = [...folders, { id: 0, name: '', ids: [...ungrouped, ...remaining], collapsed: false }]
    }

    function layout(): PhantomRuleLayout {
        return {
            folders: groups.value.filter(group => group.id).map(group => ({ name: group.name, rules: [...group.ids] })),
            ungrouped: [...groupFor(0).ids],
        }
    }

    function addFolder() {
        if (disabled() || groups.value.length > 100) return
        const id = nextId++
        groups.value.splice(groups.value.length - 1, 0, { id, name: t(k + 'new'), ids: [], collapsed: false })
        newFolder.value = id
        void nextTick(() => { newFolder.value = null })
    }
    function rename(id: number, name: string) {
        if (id && !disabled()) groupFor(id).name = name
    }
    function toggle(id: number) {
        const group = groupFor(id)
        group.collapsed = !group.collapsed
    }
    function removeFolder(id: number) {
        if (!id || disabled()) return
        const ungrouped = groupFor(0)
        ungrouped.ids.push(...groupFor(id).ids)
        ungrouped.collapsed = false
        groups.value = groups.value.filter(group => group.id !== id)
    }
    function moveFolder(id: number, index: number) {
        const from = groups.value.findIndex(group => group.id === id)
        if (disabled() || !id || from < 0 || index < 0 || index >= groups.value.length - 1) return
        const [group] = groups.value.splice(from, 1)
        groups.value.splice(index, 0, group)
    }
    function detach(id: number) {
        const group = location(id)
        if (group) group.ids.splice(group.ids.indexOf(id), 1)
    }
    function place(id: number, section: number, anchor?: number, after = false) {
        if (disabled() || id === anchor) return
        const group = groupFor(section)
        detach(id)
        const index = anchor === undefined ? -1 : group.ids.indexOf(anchor)
        group.ids.splice(index < 0 ? group.ids.length : index + Number(after), 0, id)
        group.collapsed = false
    }
    function ruleActions(id: number) {
        const current = location(id)
        if (!current) return []
        const index = current.ids.indexOf(id)
        const actions = ([-1, 1] as const).map(direction => ({
            label: t('groups.index.content.forked_tower_blood.compositions.editor.inbox.' + (direction < 0 ? 'move_up' : 'move_down')),
            icon: direction < 0 ? 'i-lucide-arrow-up' : 'i-lucide-arrow-down',
            disabled: disabled() || current.ids[index + direction] === undefined,
            onSelect: () => place(id, current.id, current.ids[index + direction], direction > 0),
        }))
        return [...actions, ...(hasFolders.value ? [{
            label: t(k + 'move'), icon: 'i-lucide-folder-input', disabled: disabled(),
            children: sections.value.map(section => ({
                label: section.name, disabled: section.id === current.id,
                icon: section.id ? 'i-lucide-folder' : 'i-lucide-list',
                onSelect: () => place(id, section.id),
            })),
        }] : [])]
    }

    function start(event: DragEvent, kind: 'rule' | 'folder', id: number) {
        if (disabled() || !event.dataTransfer) return
        event.dataTransfer.effectAllowed = 'move'
        event.dataTransfer.setData('text/plain', String(id))
        drag.value = { kind, id }
    }
    function over(event: DragEvent, section: number, rule?: number) {
        if (!drag.value || disabled()) return
        event.preventDefault()
        const rect = (event.currentTarget as HTMLElement).getBoundingClientRect()
        const after = event.clientY > rect.top + rect.height / 2
        target.value = { section, rule: drag.value.kind === 'rule' ? rule : undefined, after }
    }
    function drop() {
        const source = drag.value
        const to = target.value
        clearDrag()
        if (!source || !to) return
        if (source.kind === 'rule') {
            place(source.id, to.section, to.rule, to.after)
        } else if (source.id !== to.section) {
            const from = groups.value.findIndex(group => group.id === source.id)
            const index = groups.value.findIndex(group => group.id === to.section)
            moveFolder(source.id, index + Number(!!to.section && to.after) - Number(from < index))
        }
    }
    function clearDrag() {
        drag.value = null
        target.value = null
    }
    function dropClass(section: number, rule?: number) {
        const to = target.value
        if (!to || to.section !== section || to.rule !== rule) return ''
        if (drag.value?.kind === 'rule' && rule === undefined) return 'bg-primary/15 ring-2 ring-inset ring-primary'
        return to.after && (section !== 0 || rule !== undefined)
            ? 'shadow-[inset_0_-2px_var(--ui-primary)]' : 'shadow-[inset_0_2px_var(--ui-primary)]'
    }

    return reactive({
        sections, orderedRules, hasFolders, newFolder, reset, layout, addFolder, rename, toggle, removeFolder, moveFolder,
        detach, place, ruleActions, start, over, drop, clearDrag, dropClass,
        sectionOf: (id: number) => location(id)?.id ?? 0,
    })
}

export type PhantomRuleFolders = ReturnType<typeof usePhantomRuleFolders>
