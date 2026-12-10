export type RunJoiningRequirements = {
    discord_required: boolean
    voice: 'none' | 'listen' | 'mic'
    gather_minutes: number | null
}

export type RunJoiningInstructions = RunJoiningRequirements & {
    invite_url: string | null
    channel: string | null
    extra_steps: string | null
}

export type VisibleJoiningInstructions = RunJoiningRequirements & Partial<RunJoiningInstructions>
