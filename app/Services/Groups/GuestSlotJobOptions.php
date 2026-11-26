<?php

namespace App\Services\Groups;

use App\DTOs\LodestoneUrls;
use App\Exceptions\LodestoneFetchException;
use App\Exceptions\LodestoneParseException;
use App\Models\CharacterClass;
use App\Models\PhantomJob;
use App\Services\Lodestone\LodestoneHttpClient;
use App\Services\Lodestone\Parsers\LodestoneClassJobParser;
use Illuminate\Support\Facades\Cache;

final class GuestSlotJobOptions
{
    public function __construct(
        private readonly LodestoneHttpClient $http,
        private readonly LodestoneClassJobParser $parser,
    ) {}

    /** A null category means Lodestone had no usable progress for it. */
    public function forCharacter(string $lodestoneId): array
    {
        $key = 'guest-slot-jobs:'.$lodestoneId;
        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }

        try {
            $levels = $this->parser->parse($this->http->fetch(LodestoneUrls::fromLodestoneId($lodestoneId)->classJobUrl));
        } catch (LodestoneFetchException|LodestoneParseException) {
            $levels = [];
        }

        $options = ['character_classes' => null, 'phantom_jobs' => null];
        if ($levels !== []) {
            foreach (['character_classes' => CharacterClass::class, 'phantom_jobs' => PhantomJob::class] as $source => $model) {
                $ids = $model::all()->filter(fn ($job) => ($levels[$job->lodestoneLevelKey()] ?? 0) > 0)
                    ->map(fn ($job) => (string) $job->id)->values()->all();
                $options[$source] = $ids ?: null;
            }
        }

        Cache::put($key, $options, in_array(null, $options, true) ? now()->addMinutes(5) : now()->addHour());

        return $options;
    }
}
