<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // A released player can still have recorded attendance, including an absence.
        // Only return unplaced applications to the queue on runs that are still open.
        DB::table('activity_applications')
            ->whereIn('status', ['approved', 'on_bench'])
            ->whereIn('activity_id', DB::table('activities')->select('id')->whereNotIn('status', ['complete', 'cancelled']))
            ->whereNotExists(fn (Builder $slots) => $slots->selectRaw('1')->from('activity_slots')
                ->whereColumn('activity_id', 'activity_applications.activity_id')
                ->whereColumn('assigned_character_id', 'activity_applications.selected_character_id'))
            ->whereNotExists(fn (Builder $history) => $history->selectRaw('1')->from('activity_slot_assignments')
                ->whereColumn('activity_id', 'activity_applications.activity_id')
                ->where(fn (Builder $owner) => $owner->whereColumn('application_id', 'activity_applications.id')
                    ->orWhere(fn (Builder $manual) => $manual->whereNull('application_id')
                        ->whereColumn('character_id', 'activity_applications.selected_character_id')))
                ->whereIn('attendance_status', ['checked_in', 'late', 'missing']))
            ->update(['status' => 'pending']);

        DB::table('activity_applications')->where('status', 'approved')->update(['status' => 'assigned']);
    }

    public function down(): void
    {
        DB::table('activity_applications')->where('status', 'assigned')->update(['status' => 'approved']);
    }
};
