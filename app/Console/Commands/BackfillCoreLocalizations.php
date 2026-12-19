<?php

namespace App\Console\Commands;

use App\Models\ActivityApplicationAnswer;
use App\Models\ActivityProgressMilestone;
use App\Models\ActivitySlot;
use App\Models\ActivitySlotFieldValue;
use App\Models\ActivityType;
use App\Models\ActivityTypeVersion;
use App\Models\Group;
use App\Support\Activities\ApplicationWillingnessCopy;
use App\Support\SeedData\ActivityLocalizationCatalog;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class BackfillCoreLocalizations extends Command
{
    protected $signature = 'localization:backfill
                            {--roster-only : Limit updates to application wording and Two-headed Aevis labels}
                            {--dry-run : Preview changes without updating records}';

    protected $description = 'Translate known system defaults while preserving IDs, versions, schemas, and custom wording';

    public function handle(ActivityLocalizationCatalog $catalog): int
    {
        $fields = ['application_schema', 'progress_schema', 'prog_points'];
        if (! $this->option('roster-only')) {
            $fields = [...$fields, 'name', 'description', 'layout_schema', 'slot_schema', 'roster_summary_presets'];
        }
        $models = [
            ActivityType::class => array_map(fn (string $field) => 'draft_'.$field, $fields),
            ActivityTypeVersion::class => $fields,
            ActivityProgressMilestone::class => ['milestone_label'],
        ];
        if (! $this->option('roster-only')) {
            $models[Group::class] = ['membership_application_schema'];
            $models[ActivitySlot::class] = ['group_label', 'filled_group_label', 'slot_label'];
            $models[ActivitySlotFieldValue::class] = ['field_label'];
        }

        $counts = [];
        foreach ($models as $model => $attributes) {
            $counts[$model] = 0;
            $query = $model::query()->select(['id', ...$attributes]);
            if ($model === ActivityProgressMilestone::class && $this->option('roster-only')) {
                $query->whereIn('milestone_key', ['two-headed-aevis', 'two_headed_aevis']);
            }
            $query->chunkById(100, function ($records) use ($model, $attributes, $catalog, &$counts) {
                foreach ($records as $record) {
                    if (! $this->translateRecord($record, $attributes, $catalog)) {
                        continue;
                    }
                    if ($this->option('dry-run')) {
                        $counts[$model]++;

                        continue;
                    }
                    DB::transaction(function () use ($record, $model, $attributes, $catalog, &$counts) {
                        /** @var Model|null $locked */
                        $locked = $model::query()->lockForUpdate()->find($record->id);
                        if (! $locked) {
                            return;
                        }
                        if ($this->translateRecord($locked, $attributes, $catalog)) {
                            $counts[$model]++;
                            // Translation maintenance must not republish or change historical timestamps.
                            $locked->timestamps = false;
                            $locked->saveQuietly();
                        }
                    });
                }
            });
        }
        $counts[ActivityApplicationAnswer::class] = $this->translateAnswerLabels();
        $this->table(['Mode', 'Record type', 'Records'], collect($counts)->map(fn (int $count, string $model) => [
            $this->option('dry-run') ? 'Preview' : 'Updated', class_basename($model), $count,
        ])->values()->all());

        return self::SUCCESS;
    }

    private function translateAnswerLabels(): int
    {
        // A single wording can be copied to hundreds of thousands of answers.
        // Compare the original JSON as text on both PostgreSQL and SQLite.
        $answers = ActivityApplicationAnswer::query()->toBase()
            ->whereIn('question_type', ['multi_select', 'holster_pair_list'])
            ->whereIn('source', ['character_classes', 'phantom_jobs', 'raid_positions', 'static_options', 'bozja_holsters']);
        $label = 'cast(question_label as text)';
        $groups = (clone $answers)->selectRaw("source, question_key, {$label} as original, count(*) as total")
            ->groupBy('source', 'question_key')->groupByRaw($label)->get();

        $count = 0;
        foreach ($groups as $group) {
            $original = json_decode($group->original, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($original)) {
                continue;
            }
            $updated = ApplicationWillingnessCopy::upgradeLabel($group->source, $group->question_key, $original);
            if ($original === $updated) {
                continue;
            }
            $count += $this->option('dry-run') ? $group->total : (clone $answers)
                ->where('source', $group->source)->where('question_key', $group->question_key)
                ->whereRaw("{$label} = ?", [$group->original])
                ->update(['question_label' => json_encode($updated, JSON_THROW_ON_ERROR)]);
        }

        return $count;
    }

    private function translateRecord(Model $record, array $attributes, ActivityLocalizationCatalog $catalog): bool
    {
        foreach ($attributes as $attribute) {
            $value = $record->getAttribute($attribute);
            if (! is_array($value)) {
                continue;
            }
            if (in_array($attribute, ['draft_application_schema', 'application_schema'], true)) {
                $value = ApplicationWillingnessCopy::upgradeSchema($value);
            }
            $record->setAttribute($attribute, $this->option('roster-only')
                ? $catalog->localize($value, only: 'Two-headed Aevis')
                : $catalog->localize($value));
        }

        return $record->isDirty();
    }
}
