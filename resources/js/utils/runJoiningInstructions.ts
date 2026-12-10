import type { RunJoiningInstructions } from '@/Types/RunJoiningInstructions'
import { isValidDiscordInviteUrl } from '@/utils/discordInviteValidation'

export function emptyJoiningInstructions(): RunJoiningInstructions {
    return { discord_required: false, invite_url: null, voice: 'none', channel: null, gather_minutes: null, extra_steps: null }
}

export function validJoiningInvite(value: string): boolean {
    const url = value.trim()
    return /^https?:\/\//i.test(url) && isValidDiscordInviteUrl(url)
}

export function validJoiningInstructions(value: RunJoiningInstructions | null): boolean {
    if (!value) return true
    if (value.discord_required && !validJoiningInvite(value.invite_url ?? '')) return false
    if (value.voice !== 'none' && !value.channel?.trim()) return false
    const minutes = value.gather_minutes
    return minutes === null || (Number.isInteger(minutes) && minutes >= 0 && minutes <= 1440)
}
