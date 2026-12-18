<?php

namespace App\Services\GroupApi;

use App\Models\Activity;
use App\Models\GroupIntegration;
use App\Support\Activities\ActivityDisplayName;
use App\Support\Activities\ApplicationWillingnessCopy;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class GroupApiMockData implements GroupApiDataset
{
    public function __construct(private GroupApiSandbox $sandbox, private SandboxRunApplications $applications) {}

    public function group(GroupIntegration $integration): array
    {
        return [
            'id' => 1, 'name' => 'Starlight Expedition', 'slug' => 'starlight-expedition',
            'description' => 'A fictional group for testing your integration.', 'datacenter' => 'Light', 'join_mode' => 'invite_only',
        ];
    }

    public function runs(GroupIntegration $integration, array $filters, ?int $id, int $page, int $size): LengthAwarePaginator
    {
        return $this->sandbox->runs($integration)->when($id !== null, fn ($query) => $query->where('id', $id))
            ->when(isset($filters['from']), fn ($query) => $query->where('starts_at', '>=', $filters['from']))
            ->when(isset($filters['until']), fn ($query) => $query->where('starts_at', '<=', $filters['until']))
            ->orderBy('starts_at')->orderBy('id')->paginate($size, ['*'], 'page', $page)
            ->through(function ($run): array {
                $activity = SandboxActivityCatalog::forRun($run);
                $catalogFixture = (int) $run->version >= 3;

                return [
                    'id' => (int) $run->id, 'title' => ActivityDisplayName::localizedLabel($activity['name']) ?? $activity['slug'],
                    'activity_type' => $activity['slug'],
                    'status' => $run->status, 'starts_at' => CarbonImmutable::parse($run->starts_at, 'UTC')->toIso8601String(),
                    'duration_hours' => $catalogFixture ? 1 + $run->seed % 4 : 2, 'datacenter' => 'Light',
                    'is_public' => ! $catalogFixture || SandboxRunApplications::isPublic($activity, $run->seed),
                    'join_method' => 'application', 'external_signup_url' => null,
                    'is_recurring' => $catalogFixture && $run->seed % 4 === 0, 'overview_url' => null,
                ];
            });
    }

    private function fictionalMembers(): Collection
    {
        $people = [
            ['Ari', 'Ari Vale', 'owner', 'Lich'], ['Mira', 'Mira Wren', 'admin', 'Zodiark'],
            ['Sol', 'Sol Amber', 'moderator', 'Phoenix'], ['Ren', 'Ren Gale', 'member', 'Twintania'],
            ['Tali', 'Tali Moon', 'member', 'Odin'], ['Sera', 'Sera Voss', 'member', 'Alpha'],
        ];
        $worlds = ['Lich', 'Zodiark', 'Phoenix', 'Twintania', 'Odin', 'Alpha', 'Shiva', 'Raiden'];
        foreach (['Neri', 'Kira', 'Finn', 'Ayla', 'Emrys', 'Yuna', 'Tova', 'Rowan'] as $first) {
            foreach (['Silverleaf', 'Brightsong', 'Moonfall', 'Starling', 'Ashwood', 'Mistvale', 'Rainford', 'Sunspire'] as $last) {
                $people[] = [$first.' '.$last, $first.' '.$last, 'member', $worlds[count($people) % count($worlds)]];
            }
        }

        $foundation = CarbonImmutable::parse('2025-01-01 10:00:00', 'UTC');

        return collect($people)->map(function (array $person, int $index) use ($foundation): array {
            $characters = [[
                'name' => $person[1], 'world' => $person[3], 'lodestone_id' => (string) (901001 + $index),
                'is_primary' => true, 'verified' => $index % 9 !== 4,
            ]];
            if ($index >= 6 && $index % 4 === 0) {
                [$first, $last] = explode(' ', $person[1], 2);
                $characters[] = [
                    'name' => $first.' Dawn'.$last, 'world' => 'Zodiark', 'lodestone_id' => (string) (902001 + $index),
                    'is_primary' => false, 'verified' => $index % 8 === 0,
                ];
            }

            return [
                'id' => $index + 1, 'display_name' => $person[0], 'role' => $person[2],
                'joined_at' => $foundation->addDays($index < 6 ? 0 : $index * 2)->toIso8601String(),
                'characters' => $characters, 'discord' => null,
            ];
        });
    }

    public function members(GroupIntegration $integration, ?int $id, int $page, int $size): LengthAwarePaginator
    {
        return $this->page($this->fictionalMembers(), $id, $page, $size);
    }

    public function applications(GroupIntegration $integration, int $runId, ?int $id, int $page, int $size): LengthAwarePaginator
    {
        $run = $this->sandbox->runs($integration)->where('id', $runId)->first();
        abort_unless($run, 404);
        $activity = SandboxActivityCatalog::forRun($run);
        if ((int) $run->version >= 3) {
            return $this->applications->page($run, $activity, $this->fictionalMembers(), $id, $page, $size);
        }
        $applications = $this->sampleApplications($run, $activity);

        return $this->page($applications, $id, $page, $size);
    }

    private function sampleApplications(object $run, array $activity): Collection
    {
        $members = $this->fictionalMembers()->take(6)->values();
        $jobs = [
            [21, 'Warrior', 'WAR', 'tank'], [24, 'White Mage', 'WHM', 'healer'],
            [23, 'Bard', 'BRD', 'physical ranged dps'], [41, 'Viper', 'VPR', 'melee dps'],
            [25, 'Black Mage', 'BLM', 'magic ranged dps'], [28, 'Scholar', 'SCH', 'healer'],
        ];
        $start = CarbonImmutable::parse($run->starts_at, 'UTC');

        return collect(SandboxRunApplications::legacyPlacements($run->status))->map(function (?string $kind, int $index) use ($members, $jobs, $start, $run, $activity): array {
            $memberIndex = ($index + (int) $run->seed) % $members->count();
            $character = $members[$memberIndex]['characters'][0];
            [$classId, $className, $shorthand, $role] = $jobs[$memberIndex];
            $answers = [[
                'key' => 'preferred_character_classes', 'label' => ApplicationWillingnessCopy::localized('character_classes', 'label'), 'type' => 'multi_select',
                'source' => 'character_classes', 'value' => [(string) $classId],
            ]];
            $fields = [[
                'key' => 'character_class', 'type' => 'single_select', 'source' => 'character_classes',
                'value' => ['id' => $classId, 'name' => $className, 'shorthand' => $shorthand, 'role' => $role],
            ]];
            if ($activity['phantom_jobs']) {
                $answers[] = [
                    'key' => 'preferred_phantom_jobs', 'label' => ApplicationWillingnessCopy::localized('phantom_jobs', 'label'), 'type' => 'multi_select',
                    'source' => 'phantom_jobs', 'value' => ['1'],
                ];
                $fields[] = [
                    'key' => 'phantom_job', 'type' => 'single_select', 'source' => 'phantom_jobs',
                    'value' => ['id' => 1, 'name' => 'Phantom Bard'],
                ];
            }
            if ($activity['holsters']) {
                $answers[] = [
                    'key' => 'holster', 'label' => ['en' => 'Holster loadout'], 'type' => 'multi_select',
                    'source' => 'bozja_holsters', 'value' => [['prepop_id' => 1, 'refill_id' => 2]],
                ];
            }
            $id = (int) $run->id * 100 + $index + 1;

            return [
                'id' => $id, 'run_id' => (int) $run->id,
                'character' => ['name' => $character['name'], 'world' => $character['world'], 'lodestone_id' => $character['lodestone_id']],
                'submitted_at' => $start->subDays(3)->addMinutes($index)->toIso8601String(),
                'edited_at' => $index === 0 ? $start->subDays(2)->toIso8601String() : null,
                'status' => $run->status === Activity::STATUS_CANCELLED ? 'cancelled' : ($kind ? 'assigned' : 'pending'),
                'placement' => $kind ? [
                    'slot_id' => $id, 'kind' => $kind, 'party' => 'party-a', 'position' => $index + 1,
                    'fields' => $fields,
                ] : null,
                'answers' => $answers,
            ];
        });
    }

    private function page(Collection $items, ?int $id, int $page, int $size): LengthAwarePaginator
    {
        if ($id !== null) {
            $items = $items->where('id', $id)->values();
        }

        return new LengthAwarePaginator($items->forPage($page, $size)->values(), $items->count(), $size, $page);
    }
}
