<?php

namespace App\Services\GroupApi;

use App\Models\GroupIntegration;
use Illuminate\Pagination\LengthAwarePaginator;

/** Both environments expose identical response shapes and pagination. */
interface GroupApiDataset
{
    public function group(GroupIntegration $integration): array;

    public function runs(GroupIntegration $integration, array $filters, ?int $id, int $page, int $size): LengthAwarePaginator;

    public function members(GroupIntegration $integration, ?int $id, int $page, int $size): LengthAwarePaginator;

    public function applications(GroupIntegration $integration, int $runId, ?int $id, int $page, int $size): LengthAwarePaginator;
}
