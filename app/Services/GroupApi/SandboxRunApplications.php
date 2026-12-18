<?php

namespace App\Services\GroupApi;

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlot;
use App\Services\Groups\ActivitySlotBench;
use App\Support\RaidPositionRoles;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class SandboxRunApplications
{
    private const POSITIONS = ['mt', 'ot', 'h1', 'h2', 'm1', 'm2', 'r1', 'r2'];

    public static function isPublic(array $activity, int $seed): bool
    {
        return array_sum(array_column($activity['groups'], 'size')) + $activity['bench_size'] >= 60 || $seed % 3 !== 0;
    }

    /** The first two fixture versions always included four applications. */
    public static function legacyPlacements(string $status): array
    {
        $published = in_array($status, [Activity::STATUS_ASSIGNED, Activity::STATUS_UPCOMING, Activity::STATUS_ONGOING, Activity::STATUS_COMPLETE], true);
        $seat = $published ? ActivitySlot::SLOT_KIND_ROSTER : null;

        return [$seat, $seat, $seat, null];
    }

    public function counts(object $run, array $activity): array
    {
        if ((int) $run->version < 3) {
            $placements = self::legacyPlacements($run->status);
        } else {
            $placements = array_map(static fn (array $row) => $row[1]['kind'] ?? null, $this->plan($run, $activity));
        }
        $occupied = array_count_values(array_filter($placements));

        return [
            'applications' => count($placements),
            'assigned' => $occupied[ActivitySlot::SLOT_KIND_ROSTER] ?? 0,
            'fill_ins' => $occupied[ActivitySlot::SLOT_KIND_FILL_IN] ?? 0,
            'bench' => $occupied[ActivitySlot::SLOT_KIND_BENCH] ?? 0,
        ];
    }

    public function page(object $run, array $activity, Collection $members, ?int $id, int $page, int $size): LengthAwarePaginator
    {
        $rows = $this->plan($run, $activity);
        $base = (int) $run->id * 100000;
        if ($id !== null) {
            $index = $id - $base - 1;
            $indices = isset($rows[$index]) ? [$index] : [];
            $total = count($indices);
        } else {
            $total = count($rows);
            $indices = array_slice(array_keys($rows), ($page - 1) * $size, $size);
        }

        $start = CarbonImmutable::parse($run->starts_at, 'UTC');
        $public = self::isPublic($activity, $run->seed);
        $items = [];
        foreach ($indices as $index) {
            [$status, $seat, $position, $classHint] = $rows[$index];
            $samples = new SandboxFieldSamples($activity['pools'], $run->seed, $index, $position, $classHint, $seat['party'] ?? null);
            $submitted = $start->subDays(5)->addMinutes($index * 3);
            if ($seat !== null) {
                $seat['fields'] = $seat['kind'] === ActivitySlot::SLOT_KIND_BENCH ? [] : $samples->slotFields($activity['fields']);
            }
            $items[] = [
                'id' => $base + $index + 1, 'run_id' => (int) $run->id,
                'character' => $this->character($members, $run->seed, $index, $public),
                'submitted_at' => $submitted->toIso8601String(),
                'edited_at' => $index % 3 === 0 ? $submitted->addHours(4)->toIso8601String() : null,
                'status' => $status, 'placement' => $seat, 'answers' => $samples->answers($activity['questions']),
            ];
        }

        return new LengthAwarePaginator($items, $total, $size, $page);
    }

    private function plan(object $run, array $activity): array
    {
        $rows = [];
        $base = (int) $run->id * 100000;
        $slot = 0;
        $scheduled = $run->status === Activity::STATUS_SCHEDULED;
        $cancelled = $run->status === Activity::STATUS_CANCELLED;
        foreach ($activity['groups'] as $groupIndex => $group) {
            $hints = array_column($group['composition_hints'] ?? [], 'accepts', 'position');
            $roleCounts = [];
            $size = max(1, (int) $group['size']);
            for ($position = 1; $position <= $size; $position++) {
                $slot++;
                [$raidPosition, $classHint] = $this->position($position, $hints[$position] ?? [], $activity['pools'], $roleCounts, $run->seed);
                $offset = ($position - 1 + $run->seed + $groupIndex) % $size;
                if ($scheduled && $offset >= max(1, intdiv($size, 3))) {
                    $rows[] = [ActivityApplication::STATUS_PENDING, null, $raidPosition, $classHint];

                    continue;
                }
                // Published rosters can have an open seat. Completed examples fill every party.
                if (! $scheduled && ! $cancelled && $run->status !== Activity::STATUS_COMPLETE && $size > 1 && $groupIndex % 2 === 0 && $offset === 0) {
                    continue;
                }
                $seat = ['slot_id' => $base + $slot, 'kind' => ActivitySlot::SLOT_KIND_ROSTER, 'party' => $group['key'], 'position' => $position];
                $rows[] = [ActivityApplication::STATUS_ASSIGNED, $seat, $raidPosition, $classHint];
            }
        }

        $benchSize = $activity['bench_size'];
        $benchCount = min($benchSize, 1 + $run->seed % 3);
        for ($position = 1; $position <= $benchCount; $position++) {
            $seat = ['slot_id' => $base + $slot + $position, 'kind' => ActivitySlot::SLOT_KIND_BENCH, 'party' => ActivitySlotBench::GROUP_KEY, 'position' => $position];
            $rows[] = [ActivityApplication::STATUS_ON_BENCH, $seat, self::POSITIONS[$position - 1], null];
        }
        if (! $scheduled && $activity['groups']) {
            $group = $activity['groups'][$run->seed % count($activity['groups'])];
            $seat = ['slot_id' => $base + $slot + $benchSize + 1, 'kind' => ActivitySlot::SLOT_KIND_FILL_IN, 'party' => $group['key'], 'position' => 1];
            $rows[] = [ActivityApplication::STATUS_ASSIGNED, $seat, 'h1', null];
        }
        foreach ([ActivityApplication::STATUS_PENDING, ActivityApplication::STATUS_PENDING, ActivityApplication::STATUS_DECLINED, ActivityApplication::STATUS_WITHDRAWN] as $status) {
            $rows[] = [$status, null, self::POSITIONS[count($rows) % 8], null];
        }

        if ($cancelled) {
            foreach ($rows as $index => [$status]) {
                if (in_array($status, ActivityApplication::ACTIVE_STATUSES, true)) {
                    $rows[$index][0] = ActivityApplication::STATUS_CANCELLED;
                    $rows[$index][1] = null;
                }
            }
        }

        return $rows;
    }

    private function position(int $position, array $hints, array $pools, array &$counts, int $seed): array
    {
        if (! $hints) {
            return [self::POSITIONS[($position - 1) % 8], null];
        }
        $hint = $hints[($position + $seed) % count($hints)];
        $class = null;
        $role = $hint['key'];
        if ($hint['type'] === 'class') {
            $class = $role;
            $option = collect($pools['character_classes'] ?? [])->first(fn ($option) => strcasecmp($option['meta']['shorthand'] ?? '', $class) === 0);
            $role = $option['meta']['role'] ?? 'dps';
        }
        $codes = RaidPositionRoles::codesForHint($role);
        $index = $counts[$role] ?? 0;
        $counts[$role] = $index + 1;

        return [$codes[$index % count($codes)], $class];
    }

    private function character(Collection $members, int $seed, int $index, bool $public): array
    {
        if ($index >= $members->count() || ($public && $index % 5 === 4)) {
            $given = ['Luma', 'Zuri', 'Cael', 'Oriel', 'Sola', 'Iris', 'Rune', 'Vela'];
            $family = ['Brightwater', 'Emberwind', 'Reed', 'Dawnbrook', 'Riverstone', 'Sage', 'Ashfall', 'Starling'];
            $guest = $seed + $index;

            return ['name' => $given[$guest % 8].' '.$family[intdiv($guest, 8) % 8], 'world' => 'Raiden', 'lodestone_id' => (string) (910000000 + $guest)];
        }
        $characters = $members[($seed + $index) % $members->count()]['characters'];
        $selected = $characters[$index % count($characters)];

        return ['name' => $selected['name'], 'world' => $selected['world'], 'lodestone_id' => $selected['lodestone_id']];
    }
}
