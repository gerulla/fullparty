import type { LocalizedText } from "@/Types/Common"
import type { CharacterPickerOption } from "./Characters"
import type { RunParticipationPermissions } from "@/Types/RunAccess"
import type { RunParticipationStatus } from "./RunParticipation"
import type { PlayerPlatform } from "./Settings"
import type { RunOverviewViewerParticipation } from "./ActivityAttendee"

export type ActivityApplicationPermissions = RunParticipationPermissions & {
    can_edit_application: boolean
    can_withdraw_application: boolean
    can_manage: boolean
    has_existing_application: boolean
}

export type ApplicationQuestionOption = {
	key: string
	label: LocalizedText
	meta?: {
		icon_url?: string | null
		transparent_icon_url?: string | null
		sprite_url?: string | null
		role?: string | null
		shorthand?: string | null
		holster_type?: 'prepop' | 'refill' | null
		parent_holster_id?: number | string | null
	} | null
}

export type ApplicationQuestion = {
	key: string
	label: LocalizedText
	type: string
	source: string | null
	required?: boolean
	integer_range?: [number, number]
	help_text?: LocalizedText
	options: ApplicationQuestionOption[]
	accepts_any?: boolean
	any_label?: LocalizedText
}

export type GuestWorldOption = {
	label: string
	value: string
}

export type GuestCharacterSearchResult = {
	lodestone_id: string
	name: string
	world: string
	datacenter: string | null
	avatar_url: string | null
	profile_url: string | null
}

export type ActivityApplicantCharacter = {
	lodestone_id: string
	name: string
	world: string
	datacenter: string | null
	avatar_url: string | null
}

export type ActivityApplicationCharacterOption = CharacterPickerOption & {
	preferred_character_class_ids: string[]
	preferred_phantom_job_ids: string[]
}

export type ActivityApplicationRecord = {
	id: number
	selected_character_id: number | null
	status: string
	is_rostered: boolean
	squad: string | null
	notes: string | null
	submitted_at: string | null
	review_reason?: string | null
	applicant_character?: ActivityApplicantCharacter | null
	answers: Record<string, unknown>
}

export type RememberedApplicationDefaults = {
	selected_character_id: number | null
	notes: string | null
	answers: Record<string, unknown>
}

export type RunApplicationFormData = {
	squadOptions: string[] | null
	application: ActivityApplicationRecord | null
	applicationSchema: ApplicationQuestion[]
	rememberedApplicationDefaults: RememberedApplicationDefaults | null
	characters: ActivityApplicationCharacterOption[]
	guestCharacterSearch: { worlds: GuestWorldOption[] }
	permissions: ActivityApplicationPermissions
	acceptsApplications: boolean
}

export type SubmittedApplicationData = {
    applicationSchema: ApplicationQuestion[]
    application: ActivityApplicationRecord & { platforms: PlayerPlatform[] }
    participationStatus?: RunParticipationStatus | null
    confirmation: {
        view: 'status' | 'confirmation'
        mode: 'submitted' | 'updated'
        show_edit: boolean
        can_edit: boolean
        can_withdraw: boolean
    }
}

export type RunApplicationSubmission = {
    application_id: number
    viewer_participation: RunOverviewViewerParticipation
    pending_application_count: number
    guestAccount: string | null
}
