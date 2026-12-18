<?php

namespace App\Support\Activities;

use App\Http\Middleware\ApplyLocale;
use App\Support\RaidPositionRoles;
use Illuminate\Support\Str;

final class ApplicationWillingnessCopy
{
    private const PREVIOUS_LABELS = [
        'bozja_holsters' => ['Bevorzugte Holster-Zusammenstellungen', 'Ensembles de holsters préférés', '希望ホルダー構成'],
        'character_classes' => ['Bevorzugte Klassen', 'Spielbare Klassen', 'Classes preferees', 'Classes préférées', '希望ジョブ'],
        'phantom_jobs' => ['Bevorzugte Phantomjobs', 'Bevorzugte Phantom-Jobs', 'Spielbare Phantom-Jobs', 'Jobs fantomes preferes', 'Jobs fantômes préférés', '希望ファントムジョブ', '希望サポートジョブ'],
        'raid_positions' => ['Bevorzugte Raid-Positionen', 'Mögliche Raid-Positionen', 'Positions de raid preferees', 'Positions de raid préférées', 'Positions de raid possibles', '希望ポジション'],
    ];

    /** @return array<string, string> */
    public static function localized(string $source, string $field): array
    {
        $translations = [];
        foreach (ApplyLocale::SUPPORTED_LOCALES as $locale) {
            $translations[$locale] = __("applications.willingness.{$source}.{$field}", [], $locale);
        }

        return $translations;
    }

    public static function upgradeSchema(array $schema): array
    {
        if (is_array($schema['questions'] ?? null)) {
            $schema['questions'] = self::upgradeSchema($schema['questions']);

            return $schema;
        }

        foreach ($schema as $index => $question) {
            if (! in_array($question['type'] ?? null, ['multi_select', 'holster_pair_list'], true)) {
                continue;
            }

            $label = $question['label'] ?? [];
            $labels = is_array($label) ? $label : ['en' => $label];
            $source = $question['source'] ?? '';
            $updated = self::upgradeLabel($source, $question['key'] ?? '', $labels);
            if ($updated === $labels) {
                continue;
            }

            $schema[$index]['label'] = $updated;
            if (($labels['en'] ?? null) !== $updated['en']) {
                $help = $question['help_text'] ?? [];
                $schema[$index]['help_text'] = array_replace(
                    is_array($help) ? $help : [],
                    self::localized($source === 'static_options' ? 'raid_positions' : $source, 'hint'),
                );
            }
        }

        return $schema;
    }

    /** Older runs and their saved answers have separate copies of the same question label. */
    public static function upgradeLabel(string $source, string $key, array $labels): array
    {
        if ($source === 'static_options' && RaidPositionRoles::isPositionField(['source' => $source, 'key' => $key, 'label' => $labels])) {
            $source = 'raid_positions';
        }
        if (! isset(self::PREVIOUS_LABELS[$source])) {
            return $labels;
        }

        $english = strtolower(trim($labels['en'] ?? ''));
        if (! preg_match('/^preferred ((character )?class(es)?|(phantom )?jobs?|raid positions?|holster loadouts?)$/', $english)
            && $english !== strtolower(__("applications.willingness.{$source}.label", [], 'en'))
            && ! ($english === '' && Str::startsWith($key, ['preferred_', 'preferred-']))) {
            return $labels;
        }

        foreach (self::localized($source, 'label') as $locale => $label) {
            $current = $labels[$locale] ?? '';
            if (blank($current) || strtolower($current) === $english || in_array($current, self::PREVIOUS_LABELS[$source], true)) {
                $labels[$locale] = $label;
            }
        }

        return $labels;
    }
}
