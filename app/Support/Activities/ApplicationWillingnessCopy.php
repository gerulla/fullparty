<?php

namespace App\Support\Activities;

use App\Http\Middleware\ApplyLocale;

final class ApplicationWillingnessCopy
{
    /** @return array<string, string> */
    public static function localized(string $source, string $field): array
    {
        $translations = [];
        foreach (ApplyLocale::SUPPORTED_LOCALES as $locale) {
            $translations[$locale] = __("applications.willingness.{$source}.{$field}", [], $locale);
        }

        return $translations;
    }
}
