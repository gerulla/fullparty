export type TransferAccount = {
    id: number
    name: string
    email: string
    avatar_url: string | null
}

export type TransferCharacter = {
    id: number
    name: string
    world: string
    datacenter: string
    lodestone_id: string
    avatar_url: string | null
    user: TransferAccount | null
}
