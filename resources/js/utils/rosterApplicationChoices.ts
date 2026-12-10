import type { ActivitySlot } from '@/Types/ActivityRoster'

export function availablePartyKeys(slot: ActivitySlot | null | undefined) {
    return slot?.application_matches?.find(match => match.available_party_keys)?.available_party_keys
}

/** Submitted answers use IDs/keys. Saved slot values can also include their display metadata. */
export function rosterChoiceKeys(value: unknown): string[] {
    const entries = Array.isArray(value) ? value : [value]
    return entries.flatMap(entry => {
        const key = entry && typeof entry === 'object' ? entry.id ?? entry.key : entry
        return (typeof key === 'number' || typeof key === 'string') && key !== '' ? [String(key)] : []
    })
}

export function applicationIncludesChoice(choices: string[], key: string): boolean {
    return choices.includes('any') || choices.includes(key)
}
