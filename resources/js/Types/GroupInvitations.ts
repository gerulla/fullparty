import type { GroupHomeProfile } from './Groups'

export interface GroupInvitePageProps {
	invite: {
		token: string
		is_system: boolean
		is_personal: boolean
		status: 'pending' | 'accepted' | 'declined' | 'revoked' | 'expired'
		uses: number
		max_uses: number | null
		expires_at: string | null
		can_accept: boolean
	}
	group: GroupHomeProfile & {
		member_count: number
		current_user_is_banned: boolean
		current_user_is_member: boolean
	}
}
