<?php

namespace App\Console\Commands;

use App\Models\ActivityType;
use App\Services\ActivityTypes\ActivityTypePublishingService;
use App\Support\Activities\ApplicationWillingnessCopy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class UpgradeApplicationWording extends Command
{
    protected $signature = 'activity-types:upgrade-application-wording
                            {--dry-run : List the changes without saving or publishing}';

    protected $description = 'Publish updated availability labels and instructions for classes, Phantom Jobs and raid positions.';

    public function handle(ActivityTypePublishingService $publishing): int
    {
        $preview = (bool) $this->option('dry-run');
        $changes = DB::transaction(function () use ($publishing, $preview): array {
            $published = [];
            $draftOnly = [];
            $types = ActivityType::query()->with('currentPublishedVersion');
            if (! $preview) {
                $types->lockForUpdate();
            }

            foreach ($types->lazyById(50) as $type) {
                $current = $type->currentPublishedVersion;
                $live = ApplicationWillingnessCopy::upgradeSchema($current?->application_schema ?? []);
                $draft = ApplicationWillingnessCopy::upgradeSchema($type->draft_application_schema ?? []);
                $draftChanged = $draft !== ($type->draft_application_schema ?? []);
                if ($draftChanged && ! $preview) {
                    $type->draft_application_schema = $draft;
                    $type->save();
                }

                if ($current && $live !== ($current->application_schema ?? [])) {
                    if (! $preview) {
                        $publishing->publishApplicationSchema($type, $live);
                    }
                    $published[] = $type->slug;
                } elseif ($draftChanged) {
                    $draftOnly[] = $type->slug;
                }
            }

            return ['publish' => $published, 'draft' => $draftOnly];
        });

        foreach ($changes['publish'] as $slug) {
            $this->line(($preview ? 'Would publish' : 'Published')."  {$slug}");
        }
        foreach ($changes['draft'] as $slug) {
            $this->line(($preview ? 'Would update draft only' : 'Updated draft only')."  {$slug}");
        }
        $this->info(sprintf('Publications: %d. Draft-only updates: %d.', count($changes['publish']), count($changes['draft'])));

        return self::SUCCESS;
    }
}
