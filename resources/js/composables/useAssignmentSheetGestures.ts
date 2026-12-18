import { ref } from 'vue'

export function useAssignmentSheetGestures(isPicker: () => boolean, back: () => void, close: () => void) {
    const pull = ref(0)
    let start: Touch | null = null
    let startedAt = 0
    let direction: 'back' | 'dismiss' | null = null

    function reset() {
        start = null
        direction = null
        pull.value = 0
    }

    function touchStart(event: TouchEvent) {
        reset()
        const target = event.target
        if (event.touches.length !== 1 || !(target instanceof Element) || target.closest('input, textarea, [contenteditable="true"]')) return
        if (!isPicker()) {
            const pane = target.closest<HTMLElement>('.assignment-pane')
            if (pane ? pane.scrollTop > 0 : !target.closest('[data-slot="header"]')) return
        }
        start = event.touches[0]
        startedAt = event.timeStamp
    }

    function touchMove(event: TouchEvent) {
        if (!start) return
        if (event.touches.length !== 1) return reset()
        const dx = event.touches[0].clientX - start.clientX
        const dy = event.touches[0].clientY - start.clientY
        if (!direction) {
            if (Math.max(Math.abs(dx), Math.abs(dy)) < 10) return
            if (isPicker() && dx > Math.abs(dy)) direction = 'back'
            else if (!isPicker() && dy > Math.abs(dx)) direction = 'dismiss'
            else return reset()
        }
        if (direction === 'dismiss') {
            if (event.cancelable) event.preventDefault()
            pull.value = Math.max(0, dy)
        }
    }

    function touchEnd(event: TouchEvent) {
        if (!start || event.touches.length || event.changedTouches[0].identifier !== start.identifier) return reset()
        const dx = event.changedTouches[0].clientX - start.clientX
        const dy = event.changedTouches[0].clientY - start.clientY
        const goBack = isPicker() && dx >= 60 && dx >= 1.5 * Math.abs(dy)
        const quickPull = dy >= 50 && dy / Math.max(1, event.timeStamp - startedAt) > 0.55
        const dismiss = direction === 'dismiss' && dy > Math.abs(dx) && (dy >= 100 || quickPull)
        if ((direction === 'dismiss' || goBack) && event.cancelable) event.preventDefault()
        if (dismiss) {
            // Keep the sheet under the finger as the normal close transition starts.
            start = null
            close()
        } else {
            reset()
            if (goBack) back()
        }
    }

    return { pull, reset, listeners: {
        onTouchstartPassive: touchStart, onTouchmove: touchMove, onTouchend: touchEnd, onTouchcancel: reset,
    } }
}
