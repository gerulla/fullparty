import type { ApplicationQuestion } from '../Types/ActivityApplications'

const fieldOrder = ['character_classes', 'phantom_jobs', 'bozja_holsters', 'input', 'dropdown', 'boolean', 'textarea'] as const

export function applicationFieldKind({ type, source }: ApplicationQuestion): typeof fieldOrder[number] {
    if (type === 'boolean' || type === 'textarea') return type
    if (type === 'holster_pair_list') return 'bozja_holsters'
    if (type === 'single_select' || type === 'multi_select') {
        if (source === 'character_classes' || source === 'phantom_jobs' || source === 'bozja_holsters') return source
        return 'dropdown'
    }
    return 'input'
}

export function orderApplicationQuestions(questions: ApplicationQuestion[]) {
    return [...questions].sort((a, b) => fieldOrder.indexOf(applicationFieldKind(a)) - fieldOrder.indexOf(applicationFieldKind(b)))
}
