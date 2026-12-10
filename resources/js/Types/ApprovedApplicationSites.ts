export type ApprovedSignupRule = { label: string; host: string; path: string }

export type ApprovedApplicationSite = {
    id: number
    label: string
    urls: string[]
    group: { name: string; slug: string } | null
}
