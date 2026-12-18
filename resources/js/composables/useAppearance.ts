import { computed, ref, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'
import type { Appearance } from '../Types/Appearance'

export const APPEARANCE_STORAGE_KEY = 'fullparty-appearance'
const preference = ref<Appearance>('dark')
const page = usePage()
const isAppearanceLocked = computed(() => page.component === 'Dashboard/Groups/Activities/Show')
const appearance = computed(() => isAppearanceLocked.value ? 'dark' : preference.value)

function readAppearance(): Appearance {
    try {
        return localStorage.getItem(APPEARANCE_STORAGE_KEY) === 'light' ? 'light' : 'dark'
    } catch {
        return document.documentElement.classList.contains('light') ? 'light' : 'dark'
    }
}

/** Installed once by the main app; individual controls share useAppearance(). */
export function initializeAppearance(): () => void {
    preference.value = readAppearance()
    // Keep the first-paint mode until Inertia has mounted the initial page.
    const stop = watch(() => page.component ? appearance.value : null, value => {
        if (!value) return
        const root = document.documentElement
        root.classList.toggle('dark', value === 'dark')
        root.classList.toggle('light', value === 'light')
        root.style.colorScheme = value
    }, { immediate: true, flush: 'sync' })

    const onStorage = (event: StorageEvent) => {
        if (event.key === APPEARANCE_STORAGE_KEY || event.key === null) {
            preference.value = readAppearance()
        }
    }
    window.addEventListener('storage', onStorage)

    return () => {
        stop()
        window.removeEventListener('storage', onStorage)
    }
}

export function useAppearance() {
    function setAppearance(value: Appearance) {
        if (isAppearanceLocked.value) return
        preference.value = value
        try {
            localStorage.setItem(APPEARANCE_STORAGE_KEY, value)
        } catch { /* The current session can still switch when storage is unavailable. */ }
    }

    function toggleAppearance() {
        setAppearance(appearance.value === 'dark' ? 'light' : 'dark')
    }

    return {
        appearance,
        isAppearanceLocked,
        isDark: computed(() => appearance.value === 'dark'),
        setAppearance,
        toggleAppearance,
    }
}
