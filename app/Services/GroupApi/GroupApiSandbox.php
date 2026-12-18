<?php

namespace App\Services\GroupApi;

use App\Models\Activity;
use App\Models\GroupIntegration;
use App\Support\Activities\ActivityDisplayName;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

final class GroupApiSandbox
{
    public const STATES = [
        Activity::STATUS_SCHEDULED, Activity::STATUS_ASSIGNED, Activity::STATUS_UPCOMING,
        Activity::STATUS_ONGOING, Activity::STATUS_COMPLETE, Activity::STATUS_CANCELLED,
    ];

    private ?Connection $connection = null;

    public function __construct(private readonly SandboxActivityCatalog $catalog, private readonly SandboxRunApplications $applications) {}

    private function connection(): Connection
    {
        if ($this->connection !== null) {
            return $this->connection;
        }
        $path = config('database.connections.group_api_sandbox.database');
        if ($path !== ':memory:') {
            File::ensureDirectoryExists(dirname($path), 0700);
            if (! is_file($path) && ! touch($path)) {
                throw new \RuntimeException('Cannot initialize group integration sandbox storage.');
            }
        }

        $connection = DB::connection('group_api_sandbox');
        $connection->statement('CREATE TABLE IF NOT EXISTS mock_runs (
            id INTEGER PRIMARY KEY AUTOINCREMENT, integration_id INTEGER NOT NULL,
            template TEXT NOT NULL, version INTEGER NOT NULL, status TEXT NOT NULL,
            seed INTEGER NOT NULL, starts_at TEXT NOT NULL
        )');
        $connection->statement('CREATE INDEX IF NOT EXISTS mock_runs_schedule ON mock_runs (integration_id, starts_at, id)');

        return $this->connection = $connection;
    }

    public function runs(GroupIntegration $integration): Builder
    {
        return $this->connection()->table('mock_runs')->where('integration_id', $integration->id);
    }

    public function selections(GroupIntegration $integration): array
    {
        return $this->runs($integration)->orderByDesc('id')->get(['id', 'template', 'version', 'seed', 'status', 'starts_at'])
            ->map(function ($row) {
                $activity = SandboxActivityCatalog::forRun($row);

                return [
                    'id' => $row->id, 'activity_slug' => $activity['slug'],
                    'title' => ActivityDisplayName::localizedLabel($activity['name']) ?? $activity['slug'],
                    'status' => $row->status, 'starts_at' => CarbonImmutable::parse($row->starts_at, 'UTC')->toIso8601String(),
                    'counts' => $this->applications->counts($row, $activity),
                ];
            })->all();
    }

    public function addRun(GroupIntegration $integration, string $template, string $status): int
    {
        if (! in_array($status, self::STATES, true)) {
            throw ValidationException::withMessages(['status' => __('validation.in', ['attribute' => __('group_api_settings.mock_status')])]);
        }

        $activity = $this->catalog->snapshot($template);
        $now = now('UTC')->toImmutable()->startOfMinute();
        $start = match ($status) {
            Activity::STATUS_UPCOMING => $now->addMinutes(10),
            Activity::STATUS_ONGOING => $now->subMinutes(30),
            Activity::STATUS_COMPLETE => $now->subDay(),
            default => $now->addDays(2),
        };

        return $this->connection()->table('mock_runs')->insertGetId([
            'integration_id' => $integration->id, 'template' => json_encode($activity, JSON_THROW_ON_ERROR), 'version' => 3,
            'status' => $status, 'seed' => random_int(0, 1000000), 'starts_at' => $start->toDateTimeString(),
        ]);
    }

    public function removeRun(GroupIntegration $integration, int $id): bool
    {
        return $this->runs($integration)->where('id', $id)->delete() > 0;
    }

    public function clear(GroupIntegration $integration): void
    {
        $this->runs($integration)->delete();
    }

    public function pruneOrphanedRuns(): void
    {
        $path = config('database.connections.group_api_sandbox.database');
        if ($path !== ':memory:' && ! is_file($path)) {
            return;
        }

        $runs = $this->connection()->table('mock_runs');
        $runs->clone()->select('integration_id')->distinct()->chunkById(500, function ($rows) use ($runs): void {
            $ids = $rows->pluck('integration_id');
            $existing = GroupIntegration::query()->whereKey($ids->all())->pluck('id');
            $runs->clone()->whereIn('integration_id', $ids->diff($existing))->delete();
        }, 'integration_id');
    }
}
