export type RunApplicationStatus = 'pending' | 'assigned' | 'on_bench' | 'declined' | 'cancelled' | 'withdrawn'
export type RunParticipationStatus = RunApplicationStatus | 'checked_in' | 'late' | 'missing' | 'filled_in'
export type RunApplicationPreviewState = 'live' | 'not_applied' | RunParticipationStatus
