export type IntegrationMode = 'development' | 'production'
export type IntegrationScope = 'group:read' | 'runs:read' | 'members:read' | 'applications:read' | 'discord:read' | 'resources:read'
export type IntegrationMockRun = {
    id: number
    activity_slug: string
    title: string
    status: string
    starts_at: string
    counts: { applications: number; assigned: number; fill_ins: number; bench: number }
}
export type SandboxActivityOption = { value: string; label: string; image_url: string | null }
export type GroupIntegration = {
    id: number
    public_id: string
    name: string
    mode: IntegrationMode
    scopes: IntegrationScope[]
    development_key: boolean
    production_key: boolean
    mock_runs: IntegrationMockRun[]
}
export type GroupIntegrationSettings = {
    integrations: GroupIntegration[]
    activities: SandboxActivityOption[]
    states: Record<string, string>
    docs_url: string
}
export type IntegrationChoice = { id: number; name: string; granted: boolean | null; can_share: boolean }
export type IntegrationPrompt = { id: number; name: string; group: { name: string; slug: string } }
export type IntegrationKey = { id: number; environment: IntegrationMode; key: string | null }
