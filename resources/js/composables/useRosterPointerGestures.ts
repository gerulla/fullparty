import { onBeforeUnmount, watch, type Ref } from 'vue'
import { defaultDocument, defaultWindow, useEventListener } from '@vueuse/core'

const holdMs = 750
const doubleTapMs = 300
const scrollSlop = 8
type Point = { clientX: number; clientY: number }
type Press = {
    cell: HTMLElement
    occupant?: string
    origin: Point
    point: Point
    startedAt: number
    secondTap: boolean
    moved: boolean
    mousePointerId?: number
    shiftKey?: boolean
    ctrlKey?: boolean
    transfer?: DataTransfer
    over?: HTMLElement
}

const pointOf = ({ clientX, clientY }: Point): Point => ({ clientX, clientY })
const distance = (a: Point, b: Point) => Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY)

// Pointer-driven slot drags use the existing drop handlers and card preview.
function sendDrag(target: Element, type: string, press: Press) {
    return target.dispatchEvent(new DragEvent(type, {
        bubbles: true, cancelable: true, dataTransfer: press.transfer, shiftKey: press.shiftKey, ctrlKey: press.ctrlKey, ...press.point,
    }))
}

function scrollNearEdge(position: number, start: number, end: number) {
    const edge = Math.min(42, (end - start) / 4)
    if (position < start || position > end) return 0
    if (position < start + edge) return -Math.ceil((start + edge - position) / 4)
    if (position > end - edge) return Math.ceil((position - end + edge) / 4)
    return 0
}

export const rosterDesktopMedia = '(min-width: 80rem) and (any-pointer: fine)'

export function useRosterPointerGestures(workspace: Ref<HTMLElement | null>) {
    let active: Press | undefined
    let lastTap: Press | undefined
    let tapTimer: number
    let holdTimer: number
    let frame: number
    let suppressClick = false

    function cellAt(target: EventTarget | null, touch = false) {
        if (!(target instanceof Element)) return
        const cell = target.closest<HTMLElement>(touch ? '[data-roster-cell], [data-queue-applicant], [data-summary-seat][draggable="true"]' : '[data-roster-cell]')
        const control = target.closest('button, a, input, [aria-haspopup]')
        if (cell && workspace.value?.contains(cell) && !(control && cell.contains(control) && control !== cell)) return cell
    }

    function stillCurrent(press: Press) {
        if (!press.cell.isConnected || (press.cell.dataset.rosterOccupant ?? press.cell.dataset.queueApplicant) !== press.occupant) return false
        // The finger stays bound to its starting seat even after its party dialog closes.
        return press.cell.getClientRects().length > 0 || Boolean(press.transfer && press.cell.closest('[data-roster-party-dialog]'))
    }

    function clearTap() {
        clearTimeout(tapTimer)
        lastTap = undefined
    }

    function clearHold() {
        clearTimeout(holdTimer)
        if (active) {
            active.cell.removeAttribute('data-roster-holding')
            active.cell.style.removeProperty('--roster-hold-duration')
        }
    }

    function cancel() {
        clearHold()
        cancelAnimationFrame(frame)
        if (active?.transfer) {
            if (active.over) sendDrag(active.over, 'dragleave', active)
            // A realtime update can remove the source while the player is holding it.
            const endTarget = active.cell.isConnected ? active.cell : workspace.value?.querySelector('[data-roster-cell]')
            sendDrag(endTarget ?? document.body, 'dragend', active)
            workspace.value?.removeAttribute('data-touch-dragging')
        }
        active = undefined
    }

    function reset() {
        clearTap()
        cancel()
    }

    function updateTarget(press: Press) {
        const { clientX, clientY } = press.point
        const hit = document.elementFromPoint(clientX, clientY)?.closest<HTMLElement>('[data-roster-cell], [data-summary-seat], [data-summary-party], [data-party-surface], [data-roster-party-dialog], [data-roster-queue]')
        const target = hit && workspace.value?.contains(hit) ? hit : undefined
        if (target !== press.over) {
            if (press.over) sendDrag(press.over, 'dragleave', press)
            if (target) sendDrag(target, 'dragenter', press)
            press.over = target
        }
        // Even over a gap, dragover keeps the preview under the finger.
        return !sendDrag(target ?? document.body, 'dragover', press)
    }

    function trackDrag() {
        if (!active?.transfer) return
        if (!stillCurrent(active)) return cancel()
        if (active.moved) {
            const { clientX, clientY } = active.point
            const wall = active.cell.closest<HTMLElement>('.alliance-wall')
            const box = wall?.getBoundingClientRect()
            if (wall && box && clientY >= box.top && clientY <= box.bottom) {
                wall.scrollLeft += scrollNearEdge(clientX, Math.max(0, box.left), Math.min(innerWidth, box.right))
            }
            const dy = scrollNearEdge(clientY, 0, innerHeight)
            if (dy && !workspace.value?.querySelector('[data-roster-party-dialog][open]')) window.scrollBy({ top: dy, behavior: 'instant' })
        }
        updateTarget(active)
        frame = requestAnimationFrame(trackDrag)
    }

    function startDrag(press: Press) {
        clearHold()
        if (!stillCurrent(press) || !press.cell.draggable) return
        press.transfer = new DataTransfer()
        if (!sendDrag(press.cell, 'dragstart', press)) return cancel()
        if (press.mousePointerId === undefined) workspace.value?.setAttribute('data-touch-dragging', '')
        trackDrag()
    }

    function drop(press: Press) {
        if (press.transfer && press.moved && stillCurrent(press) && updateTarget(press) && press.over && press.over !== press.cell) {
            sendDrag(press.over, 'drop', press)
        }
        cancel()
    }

    useEventListener(defaultDocument, 'pointerdown', () => { suppressClick = false }, { capture: true })
    useEventListener(defaultDocument, 'click', event => {
        if (!suppressClick || !event.isTrusted) return
        suppressClick = false
        event.preventDefault()
        event.stopImmediatePropagation()
    }, { capture: true })

    // Reka also listens for pointerdown to open its own long-press menu. Leave that
    // available for composition hints on empty cells and use the hold for dragging players.
    useEventListener(workspace, 'pointerdown', event => {
        const smallMouse = event.pointerType === 'mouse' && matchMedia('(width < 48rem)').matches
        const cell = cellAt(event.target, smallMouse)
        const occupant = cell?.dataset.rosterOccupant ?? cell?.dataset.queueApplicant
        if (!cell || !occupant) return
        if (event.pointerType === 'touch') event.preventDefault()
        // Native drag can swallow keyboard events. Track the pointer from pickup even if the
        // modifier is first pressed halfway through the drag. Preserve focus on ordinary clicks.
        const partyDrag = smallMouse && cell.matches('[data-summary-seat], [data-queue-applicant]')
        if (event.pointerType !== 'mouse' || event.button !== 0 || !cell.draggable || !(partyDrag || matchMedia(rosterDesktopMedia).matches)) return
        if (event.shiftKey || event.ctrlKey) event.preventDefault()
        reset()
        const point = pointOf(event)
        active = { cell, occupant, origin: point, point, startedAt: performance.now(),
            moved: false, secondTap: false, mousePointerId: event.pointerId, shiftKey: event.shiftKey, ctrlKey: event.ctrlKey }
    }, { capture: true })
    useEventListener(defaultDocument, 'pointermove', event => {
        const press = active
        if (!press || press.mousePointerId !== event.pointerId) return
        if (!(event.buttons & 1)) return reset()
        press.point = pointOf(event)
        press.shiftKey = event.shiftKey
        press.ctrlKey = event.ctrlKey
        if (!press.moved && distance(press.origin, press.point) > 5) {
            press.moved = true
            startDrag(press)
        }
    }, { capture: true })
    useEventListener(defaultDocument, 'pointerup', event => {
        const press = active
        if (!press || press.mousePointerId !== event.pointerId) return
        press.point = pointOf(event)
        press.shiftKey = event.shiftKey
        press.ctrlKey = event.ctrlKey
        suppressClick = press.moved
        drop(press)
    }, { capture: true })
    useEventListener(defaultDocument, 'pointercancel', event => {
        if (active?.mousePointerId === event.pointerId) reset()
    })
    // The preview keeps receiving dragover frames even when the mouse stands still.
    useEventListener(defaultDocument, ['keydown', 'keyup'], event => {
        if (active?.mousePointerId === undefined) return
        active.ctrlKey = event.ctrlKey
        active.shiftKey = event.shiftKey
    }, { capture: true })
    useEventListener(defaultDocument, 'keydown', event => {
        if (active?.mousePointerId !== undefined && event.key === 'Escape') {
            suppressClick = active.moved
            reset()
        }
    })
    useEventListener(workspace, 'contextmenu', event => {
        if (event.isTrusted && active?.occupant) event.preventDefault()
    }, { capture: true })
    useEventListener(workspace, 'dragstart', event => {
        if (event.isTrusted && active) {
            event.preventDefault()
            event.stopPropagation()
        }
    }, { capture: true })

    useEventListener(defaultDocument, 'touchstart', (event: TouchEvent) => {
        const touch = event.touches[0]
        const cell = cellAt(event.target, true)
        const secondTap = !!lastTap && lastTap.cell === cell && stillCurrent(lastTap) && distance(lastTap.point, touch) < 28
        reset()
        if (!cell || event.touches.length !== 1) return
        const point = pointOf(touch)
        const press: Press = { cell, occupant: cell.dataset.rosterOccupant ?? cell.dataset.queueApplicant, origin: point, point, startedAt: performance.now(), secondTap, moved: false }
        active = press
        if (press.occupant && cell.draggable) {
            cell.style.setProperty('--roster-hold-duration', `${holdMs}ms`)
            cell.setAttribute('data-roster-holding', '')
            holdTimer = window.setTimeout(() => startDrag(press), holdMs)
        }
    }, { capture: true, passive: true })

    useEventListener(workspace, 'touchmove', event => {
        if (!active) return
        if (event.touches.length !== 1) return reset()
        if (active.transfer && event.cancelable) event.preventDefault()
        active.point = pointOf(event.touches[0])
        if (!active.moved && distance(active.origin, active.point) > scrollSlop) {
            active.moved = true
            clearHold()
        }
    }, { capture: true, passive: false })

    useEventListener(workspace, 'touchend', event => {
        const press = active
        if (!press) return
        const nativeTap = press.cell.matches('[data-queue-applicant], [data-summary-seat]')
        if (event.cancelable && (!nativeTap || press.transfer)) event.preventDefault() // Suppress the compatibility click.
        press.point = pointOf(event.changedTouches[0])
        const dragging = !!press.transfer
        drop(press)
        if (nativeTap || dragging || press.moved || performance.now() - press.startedAt >= holdMs || !stillCurrent(press) || press.cell.dataset.state === 'open') return
        if (press.secondTap) {
            if (press.occupant) press.cell.click()
            return
        }
        lastTap = press
        tapTimer = window.setTimeout(() => {
            clearTap()
            if (!stillCurrent(press)) return
            if (press.occupant) {
                press.cell.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true, ...press.point }))
            } else {
                press.cell.click()
            }
        }, doubleTapMs)
    }, { passive: false })

    useEventListener(workspace, 'touchcancel', reset)
    useEventListener(defaultWindow, 'blur', reset)
    useEventListener(defaultDocument, 'visibilitychange', reset)
    watch(workspace, reset)
    onBeforeUnmount(reset)
    return reset
}
