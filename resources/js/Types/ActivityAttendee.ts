import type { ActivityRosterSummaryPreset, ActivitySlot } from "@/Types/ActivityRoster"
import type { LocalizedText } from "@/Types/Common"
import type { RunVerificationStatus } from "@/Types/Characters"
import type { ActivityProgressPoint } from "@/Types/ActivityCore"
import type { ActivityProgressionMilestoneRecord } from "@/Types/ActivityProgression"
import type { RunParticipationPermissions } from "@/Types/RunAccess"
import type { RunApplicationStatus } from "@/Types/RunParticipation"
import type { VisibleJoiningInstructions } from "@/Types/RunJoiningInstructions"
import type { ApprovedSignupRule } from "@/Types/ApprovedApplicationSites"

export type PublicGroupSummary = {
	id: number
	name: string
	slug: string
	is_visible: boolean
	features: {
		calendar_sync_enabled: boolean
	}
}

export type RunOverviewGroup = PublicGroupSummary & {
	profile_picture_url: string | null
	href: string | null
	permissions?: { can_view_members: boolean }
}

export type AttendeeActivityType = {
	id: number | null
	slug: string | null
	draft_name: LocalizedText
}

export type AttendeeOrganizer = {
	id: number
	name: string
	avatar_url: string | null
}

export type AttendeeOrganizerCharacter = {
	id: number
	user_id: number
	name: string
	avatar_url: string | null
}

export type PostRunJoinSuggestion = { join_url: string; presented_url: string; dismiss_url: string }

export type ExternalRoster = { image_url: string | null; url: string | null; message: string | null }

export type RunOverviewParty = { key: string; label: string; slots: ActivitySlot[] }

export type AttendeeActivity = {
    external_signup_url?: string | null
    approved_signup_rules?: ApprovedSignupRule[]
    approved_roster_rules?: ApprovedSignupRule[]
    external_roster?: ExternalRoster | null
    is_following?: boolean
    can_follow?: boolean
    joining_instructions?: VisibleJoiningInstructions
    join_suggestion?: PostRunJoinSuggestion
    verification_status?: RunVerificationStatus | null
	id: number
	activity_type: AttendeeActivityType
	activity_type_version_id: number
	title: string | null
	description: string | null
	small_image_url: string | null
	banner_image_url: string | null
	notes: string | null
	status: string
	cancellation_reason: string | null
	starts_at: string | null
	duration_hours: number | null
	datacenter: string | null
	intensity: string | null
	min_item_level: number | null
	beginner_friendly: boolean
	run_style: string | null
	difficulty: string | null
	target_prog_point_key: string | null
	target_prog_point_label: LocalizedText | null
	furthest_progress_key: string | null
	furthest_progress_percent: number | null
	needs_application: boolean
	allow_guest_applications: boolean
	progress_entry_mode: string | null
	progress_link_url: string | null
	progress_notes: string | null
	completed_at: string | null
	slot_count: number
	assigned_slot_count: number
	pending_application_count: number
	organized_by: AttendeeOrganizer | null
	organized_by_character: AttendeeOrganizerCharacter | null
	prog_points: ActivityProgressPoint[]
	roster_summary_presets: ActivityRosterSummaryPreset[]
	progress_milestones: ActivityProgressionMilestoneRecord[]
	slots: ActivitySlot[]
}

export type ActivityOverviewPermissions = RunParticipationPermissions & {
	can_manage: boolean
}

export type RunOverviewViewerParticipation = {
	application: {
		status: RunApplicationStatus
		marked_missing: boolean
		character_name: string | null
		avatar_url: string | null
		world: string | null
		datacenter: string | null
		can_edit: boolean
		url: string | null
		view_url: string | null
		guest_access_token?: string
	} | null
	placement: {
		slot_id: number
		slot_kind: ActivitySlot['slot_kind']
		group_label: LocalizedText
		slot_label: LocalizedText
		position_in_group: number | null
		character_name: string | null
	} | null
}
