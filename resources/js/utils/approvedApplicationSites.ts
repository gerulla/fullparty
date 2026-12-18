import type { ApprovedSignupRule } from '../Types/ApprovedApplicationSites'

export function approvedApplicationLabel(destination: URL | null, rules: readonly ApprovedSignupRule[]): string | null {
    if (!destination || destination.protocol !== 'https:' || destination.port || destination.username || destination.password) {
        return null
    }

    const path = destination.pathname
    if (/%(?:2f|5c|25)/i.test(path)) return null

    const match = rules.find(rule => destination.hostname === rule.host
        && (rule.path === '/' || path === rule.path || path.startsWith(rule.path + '/')))
    return match?.label ?? null
}
