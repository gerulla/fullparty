import { nextTick, onBeforeUnmount, ref, watch, type Ref } from 'vue'
import { defaultDocument, defaultWindow, useEventListener } from '@vueuse/core'

const dwellMs = 500

export function useRosterPartyDialog(enabled: Ref<boolean>) {
    const dialog = ref<HTMLDialogElement | null>(null)
    const partyKey = ref<string | null>(null)
    const hoveringParty = ref<string | null>(null)
    let timer: ReturnType<typeof setTimeout> | undefined
    const leaving = ref(false)
    let entered = false

    function clearDwell() {
        clearTimeout(timer)
        hoveringParty.value = null
        leaving.value = false
    }

    async function open(key: string, fromDrag = false) {
        clearDwell()
        if (!enabled.value) return
        partyKey.value = key
        entered = !fromDrag
        await nextTick()
        if (partyKey.value === key && dialog.value && !dialog.value.open) dialog.value.showModal()
    }

    function close() {
        clearDwell()
        dialog.value?.close()
        partyKey.value = null
    }

    function hoverParty(key: string) {
        if (!enabled.value || partyKey.value !== null || hoveringParty.value === key) return
        clearDwell()
        hoveringParty.value = key
        timer = setTimeout(() => open(key, true), dwellMs)
    }

    function hoverDialog(outside: boolean) {
        if (!outside) {
            entered = true
            clearDwell()
        } else if (entered && !leaving.value) {
            clearDwell()
            leaving.value = true
            timer = setTimeout(close, dwellMs)
        }
    }

    useEventListener(defaultDocument, ['dragend', 'drop'], clearDwell)
    useEventListener(defaultWindow, 'blur', clearDwell)
    watch(enabled, value => { if (!value) close() })
    onBeforeUnmount(close)
    return { dialog, partyKey, hoveringParty, leaving, dwellMs, open, close, hoverParty, hoverDialog, clearDwell }
}
