type SetupMotion = {
    stage: HTMLElement
    surface: HTMLElement
    contents: HTMLElement
    avatar: HTMLElement
    signal: AbortSignal
    onImpact: () => void
    onSeal: () => void
}

export async function playSetupMotion({ stage, surface, contents, avatar, signal, onImpact, onSeal }: SetupMotion) {
    const box = surface.getBoundingClientRect()
    const portrait = avatar.getBoundingClientRect()
    const diameter = Math.min(68, portrait.width * 0.49)
    const startX = box.width / 2
    const startY = box.height / 2
    // The orb meets the ring at half past one, where both strokes start.
    const radius = portrait.width / 2 + 2
    const endX = portrait.left - box.left + portrait.width / 2 + radius * Math.SQRT1_2
    const endY = portrait.top - box.top + portrait.height / 2 - radius * Math.SQRT1_2
    const bendX = Math.min(box.width - diameter / 2, startX + box.width * 0.31)
    const rise = startY - endY
    const path = `M ${startX} ${startY}
        C ${startX + (bendX - startX) * 0.7} ${startY}, ${bendX} ${startY - rise * 0.08}, ${bendX} ${startY - rise * 0.33}
        C ${bendX} ${endY - rise * 0.22}, ${endX + (bendX - endX) * 0.35} ${endY - rise * 0.34}, ${endX} ${endY}`.replace(/\s+/g, ' ')
    const animations: Animation[] = []
    const animate = (el: Element, frames: Keyframe[], timing: KeyframeAnimationOptions) => {
        const animation = el.animate(frames, { easing: 'ease-in-out', fill: 'both', ...timing })
        animations.push(animation)
        return animation
    }
    const cancel = () => animations.forEach(animation => animation.cancel())
    signal.throwIfAborted()
    signal.addEventListener('abort', cancel, { once: true })
    try {
        const background = getComputedStyle(surface).backgroundColor
        stage.style.height = box.height + 'px'
        Object.assign(surface.style, {
            position: 'absolute', left: '0', top: '0', overflow: 'hidden', zIndex: '2',
            offsetPath: `path("${path}")`, offsetAnchor: 'center', offsetRotate: '0deg',
        })
        Object.assign(contents.style, { position: 'absolute', left: '50%', top: '50%', translate: '-50% -50%', width: box.width + 'px' })
        const card = { width: box.width + 'px', height: box.height + 'px', borderRadius: '16px', backgroundColor: background }
        const orb = { width: diameter + 'px', height: diameter + 'px', borderRadius: '50%', backgroundColor: 'var(--setup-ink)', boxShadow: 'none' }
        const cardIntro = { delay: 1000, duration: 700 }
        animate(contents, [
            { opacity: 1, transform: 'scale(1)', offset: 0 },
            { opacity: 0.86, transform: 'scale(.36,.88)', offset: 0.53 },
            { opacity: 0, transform: 'scale(.1,.42)', offset: 0.84 },
            { opacity: 0, transform: 'scale(.1,.42)', offset: 1 },
        ], cardIntro)
        await animate(surface, [
            { ...card, offset: 0 },
            { width: Math.max(diameter * 1.5, box.width * 0.26) + 'px', height: box.height * 0.9 + 'px', borderRadius: '18px', offset: 0.53 },
            orb,
        ], cardIntro).finished
        await animate(surface, [
            { offsetDistance: '0%', transform: 'scale(1)' },
            { offsetDistance: '100%', transform: 'scale(.50)' },
        ], { duration: 870, easing: 'cubic-bezier(.4,0,.35,1)' }).finished

        onImpact()
        animate(surface, [{ opacity: 1, transform: 'scale(.5)' }, { opacity: 0, transform: 'scale(0)' }], { duration: 230, easing: 'ease-in' })
        await animate(stage, [
            { height: box.height + 'px', marginBottom: getComputedStyle(stage).marginBottom },
            { height: '0px', marginBottom: '0px' },
        ], { duration: 630, easing: 'cubic-bezier(.3,0,.15,1)' }).finished
        onSeal()
    } finally {
        signal.removeEventListener('abort', cancel)
        cancel()
        for (const element of [stage, surface, contents]) element.removeAttribute('style')
    }
}
