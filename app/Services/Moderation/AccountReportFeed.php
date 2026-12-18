<?php

namespace App\Services\Moderation;

use App\Models\ContentReport;
use App\Models\User;
use Illuminate\Pagination\CursorPaginator;

class AccountReportFeed
{
    public function forUser(User $user, bool $resolved): CursorPaginator
    {
        $reports = ContentReport::query()
            ->where('reporter_id', $user->id)
            ->whereHas('moderationCase', fn ($query) => $query->where('status', $resolved ? '=' : '!=', 'resolved'))
            ->with([
                'moderationCase:id,target_type,title,status',
                'moderationCase.feedback' => fn ($query) => $query
                    ->select('id', 'moderation_case_id', 'item_title', 'template', 'message', 'created_at')
                    ->where('audience', 'reporter')
                    ->whereHas('recipients', fn ($query) => $query->where('user_id', $user->id))
                    ->latest('id')->limit(1),
            ])
            ->orderByDesc('id')
            ->cursorPaginate(20, ['id', 'moderation_case_id', 'reason', 'details', 'created_at'])
            ->withQueryString();

        return $reports->through(function (ContentReport $report) {
            $case = $report->moderationCase;
            $decision = $case->feedback->first();

            return [
                'id' => $report->id,
                'title' => $case->title,
                'type' => $case->target_type,
                'reason' => $report->reason,
                'details' => $report->details,
                'status' => $case->status,
                'submitted_at' => $report->created_at->toIso8601String(),
                'decision' => $decision ? [
                    'template' => $decision->template,
                    'item_title' => $decision->item_title,
                    'message' => $decision->message,
                    'sent_at' => $decision->created_at->toIso8601String(),
                ] : null,
            ];
        });
    }
}
