<?php

namespace App\Console\Commands;

use App\Http\Middleware\ApplyLocale;
use App\Models\ActivityType;
use App\Services\ActivityTypes\ActivityTypePublishingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

class AddDrsApplicationSuns extends Command
{
    protected $signature = 'activity-types:add-drs-suns {--dry-run : Preview the catalog changes without writing}';

    protected $description = 'Add optional Resistance honors to the DRS application draft and publish a new version for future runs.';

    public function handle(ActivityTypePublishingService $publishing): int
    {
        try {
            $message = DB::transaction(function () use ($publishing): string {
                $type = ActivityType::where('slug', 'delubrum-reginae-savage')->where('is_active', true)->lockForUpdate()->first();
                $published = $type?->currentPublishedVersion;
                if (! $published) {
                    throw new UnexpectedValueException('No active, published Delubrum Reginae (Savage) activity type was found.');
                }

                $publishedSchema = $published->application_schema ?? [];
                $draftSchema = $type->draft_application_schema ?? [];
                $updatedPublished = $this->addQuestions($publishedSchema);
                $updatedDraft = $this->addQuestions($draftSchema);
                if ($updatedPublished === $publishedSchema && $updatedDraft === $draftSchema) {
                    return "DRS v{$published->version} and its draft already have the three Suns questions.";
                }

                if ($this->option('dry-run')) {
                    $nextVersion = (int) $type->versions()->max('version') + 1;

                    return $updatedPublished === $publishedSchema
                        ? 'Would add the missing Suns questions to the DRS draft only.'
                        : "Would publish DRS v{$nextVersion} with the three Suns questions. Existing runs keep their versions.";
                }

                $type->draft_application_schema = $updatedDraft;
                if ($updatedPublished === $publishedSchema) {
                    $type->save();

                    return 'Added the missing Suns questions to the DRS draft.';
                }

                $version = $publishing->publishApplicationSchema($type, $updatedPublished);

                return "Published DRS v{$version->version} with the three Suns questions. Existing runs keep their versions.";
            });
        } catch (UnexpectedValueException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $this->info($message);

        return self::SUCCESS;
    }

    private function addQuestions(array $schema): array
    {
        if (! array_is_list($schema)) {
            throw new UnexpectedValueException('The DRS application schema must be a list of questions.');
        }

        $byKey = collect($schema)->keyBy('key');
        foreach (['suns_of_fortitude', 'suns_of_valor', 'suns_of_succor'] as $key) {
            $existing = $byKey->get($key);
            if ($existing !== null) {
                if (($existing['type'] ?? null) !== 'number' || ($existing['required'] ?? false)
                    || ($existing['integer_range'] ?? null) !== [0, 10]) {
                    throw new UnexpectedValueException("The existing question '{$key}' has a different definition. No changes were made.");
                }

                continue;
            }

            $labels = [];
            foreach (ApplyLocale::SUPPORTED_LOCALES as $locale) {
                $labels[$locale] = __("groups.activities.bozjan_suns.{$key}", [], $locale);
            }
            $schema[] = [
                'key' => $key, 'label' => $labels, 'type' => 'number', 'required' => false,
                'integer_range' => [0, 10],
            ];
        }

        return $schema;
    }
}
