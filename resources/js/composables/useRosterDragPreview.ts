import { onBeforeUnmount, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { getRosterSlotDragData, isQueueApplicationDrag, isRosterSlotDrag, rosterReassignmentMode } from '@/components/Groups/Activities/rosterDragData'
import { availablePartyKeys } from '@/utils/rosterApplicationChoices'
import { rosterDesktopMedia } from '@/composables/useRosterPointerGestures'

function collapseApplicantCard(holder: HTMLElement, card: HTMLElement, offsetX: number, offsetY: number) {
    const portrait = card.querySelector<HTMLElement>('[data-queue-avatar]')
    if (!portrait) return

    // Measure before the holder follows the pointer or tilts. Both layers share
    // the same hotspot, even when the host picks up the far corner of a card.
    const rect = card.getBoundingClientRect()
    const face = portrait.getBoundingClientRect()
    const left = face.left - rect.left
    const top = face.top - rect.top
    const endX = offsetX - face.width / 2
    const endY = offsetY - face.height / 2
    const avatar = portrait.cloneNode(true) as HTMLElement
    Object.assign(avatar.style, { position: 'absolute', left: `${left}px`, top: `${top}px`, width: `${face.width}px`, height: `${face.height}px` })
    portrait.style.visibility = 'hidden'
    holder.append(avatar)
    holder.style.transformOrigin = `${offsetX}px ${offsetY}px`
    card.style.transformOrigin = 'top left'

    const motion: KeyframeAnimationOptions = {
        duration: matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 480,
        easing: 'cubic-bezier(.45,0,.2,1)',
        fill: 'both',
    }
    card.animate([
        { offset: .08, transform: 'none', borderRadius: getComputedStyle(card).borderRadius, opacity: 1 },
        { transform: `translate(${endX}px, ${endY}px) scale(${face.width / rect.width}, ${face.height / rect.height})`, borderRadius: '50%', opacity: 0 },
    ], motion)
    avatar.animate([
        { offset: .08, transform: 'none', boxShadow: '0 0 0 1px rgb(128 128 128 / .25)' },
        { transform: `translate(${endX - left}px, ${endY - top}px)`, boxShadow: '0 0 0 2px rgb(255 255 255 / .9), 0 3px 12px rgb(0 0 0 / .55)' },
    ], motion)
}

export function useRosterDragPreview(previewParties: Readonly<Ref<boolean>>, previewSquad: Readonly<Ref<boolean>>) {
    const { t } = useI18n()
    let finish: (() => void) | undefined

    function attachShortcutHints(holder: HTMLElement, canPreviewParties: boolean) {
        const canReassign = matchMedia(rosterDesktopMedia).matches
        const stack = document.createElement('div')
        stack.className = 'absolute bottom-full left-1/2 mb-2 grid w-max -translate-x-1/2 justify-items-center gap-1'
        const hint = document.createElement('div')
        hint.className = 'flex items-center gap-2 rounded-lg bg-black px-2.5 py-1.5 text-xs font-semibold leading-none text-white shadow-lg'
        const keycap = document.createElement('kbd')
        keycap.className = 'rounded border border-white/35 px-1 py-0.5 font-sans text-[11px] leading-none'
        keycap.textContent = t('groups.activities.management.messages.ctrl_key')
        const shiftIcon = document.createElement('img')
        shiftIcon.src = '/keycaps/shift.svg'
        shiftIcon.alt = ''
        shiftIcon.className = 'size-5'
        const label = document.createElement('span')
        hint.append(keycap, shiftIcon, label)
        hint.hidden = true
        function previewHint(key: string, text: string) {
            const badge = document.createElement('div')
            badge.className = hint.className
            const icon = document.createElement('img')
            icon.src = '/keycaps/' + key + '.svg'
            icon.alt = ''
            icon.className = 'size-5'
            badge.append(icon, text)
            return badge
        }
        const partyHint = previewHint('p', t('groups.activities.management.messages.valid_parties_only'))
        const squadHint = previewHint('s', t('groups.activities.management.messages.squad_info'))
        stack.append(hint, partyHint, squadHint)
        holder.append(stack)

        let currentMode: ReturnType<typeof rosterReassignmentMode> = null
        return (event: MouseEvent) => {
            partyHint.hidden = !(canPreviewParties && previewParties.value)
            squadHint.hidden = !previewSquad.value
            const mode = canReassign ? rosterReassignmentMode(event) : null
            if (mode === currentMode) return
            currentMode = mode
            holder.toggleAttribute('data-reassignment', !!mode)
            hint.hidden = !mode
            if (!mode) return
            const ctrl = mode === 'unrestricted'
            keycap.hidden = !ctrl
            shiftIcon.hidden = ctrl
            label.textContent = t(ctrl ? 'groups.activities.management.messages.reassignment' : 'groups.activities.management.messages.filtered_reassignment')
        }
    }

    function start(event: DragEvent) {
        if (event.defaultPrevented || !event.dataTransfer || !(event.target instanceof Element)) return
        if (!isRosterSlotDrag(event) && !isQueueApplicationDrag(event)) return
        const source = event.target.closest<HTMLElement>('[draggable="true"]')
        if (!source) return
        finish?.()

        const rect = source.getBoundingClientRect()
        const partyDialog = source.closest('.roster-editor')?.querySelector<HTMLDialogElement>('[data-roster-party-dialog]')
        const holder = document.createElement('div')
        const applicant = isQueueApplicationDrag(event) && source.hasAttribute('data-queue-applicant')
        holder.className = 'roster-carried-card fixed top-0 left-0 z-[10000] pointer-events-none dark:[--ui-primary:var(--color-brand-400)]'
        if (!applicant) holder.className += ' rounded-lg bg-elevation-1 shadow-2xl ring-1 ring-default data-[reassignment]:outline-2 data-[reassignment]:outline-white data-[reassignment]:-outline-offset-1 dark:bg-elevation-3'
        holder.inert = true
        holder.setAttribute('aria-hidden', 'true')
        holder.style.width = `${rect.width}px`
        holder.style.fontFamily = getComputedStyle(source).fontFamily

        const card = source.cloneNode(true) as HTMLElement
        card.removeAttribute('id')
        card.querySelectorAll('[id]').forEach(node => node.removeAttribute('id'))
        card.removeAttribute('draggable')
        card.removeAttribute('data-queue-applicant')
        card.removeAttribute('data-summary-seat')
        card.style.height = `${rect.height}px`
        // Vue can dim the source before dragstart finishes bubbling to the workspace.
        card.style.opacity = '1'
        card.style.filter = 'none'
        card.style.scale = 'none'
        card.style.transition = 'none'
        card.style.transform = 'none'
        holder.append(card)
        document.body.append(holder)

        const updateHints = isRosterSlotDrag(event)
            ? attachShortcutHints(holder, !!availablePartyKeys(getRosterSlotDragData(event)))
            : undefined

        // A painted, empty canvas also suppresses the native drag image in Firefox.
        const blank = document.createElement('canvas')
        blank.width = blank.height = 1
        blank.getContext('2d')?.clearRect(0, 0, 1, 1)
        holder.append(blank)
        blank.style.position = 'absolute'
        event.dataTransfer.setDragImage(blank, 0, 0)

        const offsetX = Math.min(Math.max(0, event.clientX - rect.left), rect.width)
        const offsetY = Math.min(Math.max(0, event.clientY - rect.top), rect.height)
        if (applicant) collapseApplicantCard(holder, card, offsetX, offsetY)
        function move(point: MouseEvent) {
            // A native modal is in the top layer, above even the fixed drag preview.
            const layer = partyDialog?.open ? partyDialog : document.body
            if (holder.parentElement !== layer) layer.append(holder)
            holder.hidden = false
            updateHints?.(point)
            holder.style.transform = `translate3d(${point.clientX - offsetX}px, ${point.clientY - offsetY}px, 0) rotate(1deg)`
        }
        function leave(event: DragEvent) {
            if (!event.relatedTarget) holder.hidden = true
        }
        function stop() {
            holder.remove()
            document.removeEventListener('dragover', move, true)
            document.removeEventListener('dragleave', leave, true)
            document.removeEventListener('drop', stop, true)
            document.removeEventListener('dragend', stop, true)
            window.removeEventListener('blur', stop)
            finish = undefined
        }
        move(event)
        document.addEventListener('dragover', move, true)
        document.addEventListener('dragleave', leave, true)
        document.addEventListener('drop', stop, true)
        document.addEventListener('dragend', stop, true)
        window.addEventListener('blur', stop)
        finish = stop
    }
    onBeforeUnmount(() => finish?.())
    return start
}
