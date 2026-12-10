import type { LocalizedText } from "@/Types/Common"
import type { ActivityProgressPoint, ActivityStatus } from "@/Types/ActivityCore"
import type { QueueFilterField } from "@/Types/ActivityQueue"
import type { ActivityCompositionClassOption, ActivityMissingAssignment, ActivityRosterSummaryPreset, ActivitySlot, ActivitySlotCompositionHint } from "@/Types/ActivityRoster"

export const rosterEditorTabs = ['roster', 'assignments', 'operations'] as const
export type RosterEditorTab = typeof rosterEditorTabs[number]

export type RosterSquadMember = { application_id: number; squad_id: number; name: string | null }
export type RosterSquadChange = RosterSquadMember | { application_id: number; squad_id: null }
export type RosterSquadStatus = 'waiting' | 'partial' | 'together' | 'split'

export type RosterEditorPage = {
    group: {
        id: number
        name: string
        slug: string
        current_user_role: string | null
        permissions: { can_manage_activities: boolean }
    }
    activity: { id: number; externally_managed?: boolean }
}

export type DuplicateActivityPayload = {
	title: string
	starts_at: string
	status: 'draft' | 'scheduled'
	copy_roster: boolean
	copy_bench: boolean
	copy_fill_ins: boolean
}

export type ActivityProgressMilestone = {
	id: number
	milestone_key: string
	milestone_label: LocalizedText
	kills: number
	best_progress_percent: number | null
}

export type CompletionProgressRow = {
    key: string
    label: string
    bannerUrl?: string | null
    isPoint: boolean
    isCheckpoint: boolean
}

export type CompletionMilestoneInput = {
    kills: string
    best_progress_percent: string
}

export type ActivityManagementProgressMilestone = ActivityProgressMilestone & {
	sort_order: number
	source: string | null
	notes: string | null
}

export type ActivityPartyFinderInfo = {
	character_name: string
	world: string
	password: string
	published_at: string | null
}

export type PartyFinderCharacter = Pick<ActivityPartyFinderInfo, 'character_name' | 'world'> & {
    avatar_url?: string | null
}

export type PartyFinderCharacterOption = {
    id: number
    name: string
    world: string
    avatar_url: string | null
    group: 'own' | 'admins' | 'moderators' | 'members'
}

export type ActivityManagementWarning = {
	id: number
	type: "raid_leader_withdrawn" | string
	severity: "warning" | "error"
	payload: {
		application_id?: number | null
		user_id?: number | null
		character_id?: number | null
		character_name?: string | null
		slot_id?: number | null
		slot_key?: string | null
		slot_label?: LocalizedText | null
		group_key?: string | null
		group_label?: LocalizedText | null
	}
	occurred_at: string | null
	dismissed_at: string | null
}

export type ActivityCompletionPreviewMilestone = {
	milestone_key: string
	kills: number
	best_progress_percent: number | null
}

export type CompletionReportPreview = {
	report_code: string | null
	report_title: string | null
	suggested_furthest_progress_key: string | null
	milestones: ActivityCompletionPreviewMilestone[]
}

export type CompletionReportSource = { group: string; activity: number } | { sample: CompletionReportPreview }

export type CompletionAttendanceSlot = Pick<ActivitySlot, 'id' | 'assigned_character_id' | 'attendance_status' | 'is_bench' | 'state_token'>

export type RunCompletionPayload = {
    attendance_reviewed: boolean
    progress_entry_mode: 'manual' | 'fflogs' | null
    progress_link_url: string | null
    progress_notes: string | null
    furthest_progress_key: string | null
    milestones: Array<ActivityCompletionPreviewMilestone & { best_progress_percent: number }>
}

export type RunConfirmationContext = Pick<ActivityDetails,
    'starts_at' | 'is_public' | 'allow_guest_applications' | 'needs_application' | 'pending_application_count' | 'external_signup_url'
> & { slots: Pick<ActivitySlot, 'assigned_character_id'>[] }

export type FflogsEncounterProgress = {
	encounter_id: number
	name: string
	kills: number
	progress: number
}

export type FflogsProgressResponse = {
	title: string
	zone_id: number
	encounters: FflogsEncounterProgress[]
	encounter_count: number
	total_kills: number
} | null

export type RecurringRunOptions = {
    mode: 'count' | 'ongoing'
    remaining: number | null
    future_count: number
    frequency: string
    scheduled_ahead: number
    auto_schedule: boolean
    max_fixed: number
    rolling_window: number
    revision: string
}

export type RunInviteCharacter = {
    id: number
    name: string | null
    world: string | null
    avatar_url: string | null
    party: { key: string; label: LocalizedText } | null
    character_class: { name: string; icon_url: string | null } | null
    phantom_job: { name: string; icon_url: string | null } | null
}

export type RunInviteCandidate = {
    user_id: number
    characters: RunInviteCharacter[]
    can_invite: boolean
    invitation: { status: string } | null
}

export type ActivityDetails = {
    external_signup_url?: string | null
    external_roster?: import('./ActivityAttendee').ExternalRoster | null
    can_manage_series: boolean
    can_invite_attendees: boolean
    uses_group_phantom_compositions: boolean
    can_stop_series: boolean
	id: number
	discord_participant_sync_available_from: string | null
	activity_type: {
		id: number | null
		slug: string | null
		draft_name: LocalizedText
	}
	activity_type_version_id: number
	fflogs_zone_id: number | null
	difficulty: string | null
	title: string | null
	description: string | null
	small_image_url: string | null
	banner_image_url: string | null
	notes: string | null
	status: ActivityStatus
	cancellation_reason: string | null
	starts_at: string | null
	duration_hours: number | null
	datacenter: string | null
	intensity: string | null
	min_item_level: number | null
	beginner_friendly: boolean
	run_style: string | null
	target_prog_point_key: string | null
	furthest_progress_key: string | null
	furthest_progress_percent: number | null
	is_public: boolean
	needs_application: boolean
	allow_guest_applications: boolean
	secret_key: string | null
	progress_entry_mode: string | null
	progress_link_url: string | null
	progress_notes: string | null
	completed_at: string | null
	party_finder_info: ActivityPartyFinderInfo | null
	organized_by: {
		id: number
		name: string
		avatar_url: string | null
	} | null
	organized_by_character: {
		id: number
		user_id: number
		name: string
		avatar_url: string | null
	} | null
	slot_count: number
	bench_slot_count: number
	fill_in_slot_count: number
	application_count: number
	squad_members: RosterSquadMember[]
	pending_application_count: number
	management_warnings: ActivityManagementWarning[]
	progress_milestone_count: number
	can_use_fflogs_completion: boolean
	prog_points: ActivityProgressPoint[]
	roster_summary_presets: ActivityRosterSummaryPreset[]
	slot_field_definitions: QueueFilterField[]
	composition_class_options: ActivityCompositionClassOption[]
	slots: ActivitySlot[]
	missing_assignments: ActivityMissingAssignment[]
	progress_milestones: ActivityManagementProgressMilestone[]
}

export type ActivityManagementPatch = {
	squad_member_change?: RosterSquadChange
	type?: "reload"
	reason?: string
	updated_slots?: ActivitySlot[]
	removed_slot_ids?: number[]
	updated_slot_composition_hints?: Array<{
		slot_id: number
		composition_hints: ActivitySlotCompositionHint[]
		shift_drop_positions?: ActivitySlot['shift_drop_positions']
		shift_drop_class_roles?: ActivitySlot['shift_drop_class_roles']
	}>
	pending_application_count?: number
	queue_invalidate?: boolean
	queue_change_reason?: "application_created" | "application_updated" | "application_withdrawn" | string
	queue_new_application_count?: number
	queue_new_application_ids?: number[]
	queue_updated_application_names?: string[]
	queue_withdrawn_application_names?: string[]
	queue_application_sync_ids?: number[]
	queue_application_remove_ids?: number[]
	upsert_management_warnings?: ActivityManagementWarning[]
	remove_management_warning_ids?: number[]
	upsert_missing_assignments?: ActivityDetails["missing_assignments"]
	remove_missing_assignment_ids?: number[]
}

export type { SlotDesignation } from "@/Types/ActivityRoster"
