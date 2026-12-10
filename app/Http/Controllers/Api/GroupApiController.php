<?php

namespace App\Http\Controllers\Api;

use App\Models\GroupIntegration;
use App\Services\GroupApi\GroupApiDataset;
use App\Services\GroupApi\GroupApiLiveData;
use App\Services\GroupApi\GroupApiMockData;
use App\Services\GroupApi\PublishedGroupResources;
use App\Services\GroupApi\SandboxResources;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\Response;

final class GroupApiController
{
    public function __construct(
        private GroupApiLiveData $live,
        private GroupApiMockData $mock,
        private PublishedGroupResources $publishedResources,
        private SandboxResources $sandboxResources,
    ) {}

    private function resourceLibrary(Request $request): PublishedGroupResources|SandboxResources
    {
        return $request->attributes->get('groupIntegrationSandbox') ? $this->sandboxResources : $this->publishedResources;
    }

    public function resources(Request $request): JsonResponse
    {
        return $this->result($this->resourceLibrary($request)->listing($this->integration($request), ...$this->pagination($request, null)), null);
    }

    public function resource(Request $request, string $resource): JsonResponse
    {
        return response()->json(['data' => $this->resourceLibrary($request)->detail($this->integration($request), $this->id($resource))]);
    }

    public function resourceAsset(Request $request, string $resource, string $image): Response
    {
        return $this->resourceLibrary($request)->asset($this->integration($request), $this->id($resource), $image);
    }

    public function resourceCommands(Request $request): JsonResponse
    {
        return $this->result($this->resourceLibrary($request)->commands($this->integration($request), ...$this->pagination($request, null)), null);
    }

    public function resourceCommand(Request $request, string $command): JsonResponse
    {
        return response()->json(['data' => $this->resourceLibrary($request)->command($this->integration($request), strtolower($command))]);
    }

    public function group(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->dataset($request)->group($this->integration($request))]);
    }

    public function runs(Request $request, ?string $run = null): JsonResponse
    {
        $run = $this->id($run);
        $filters = $run !== null ? [] : $request->validate([
            'from' => ['sometimes', 'required', 'date'],
            'until' => ['sometimes', 'required', 'date', ...($request->has('from') ? ['after_or_equal:from'] : [])],
        ]);
        foreach (array_keys($filters) as $key) {
            $filters[$key] = $request->date($key)->utc();
        }

        return $this->result($this->dataset($request)->runs($this->integration($request), $filters, $run, ...$this->pagination($request, $run)), $run);
    }

    public function members(Request $request, ?string $member = null): JsonResponse
    {
        $member = $this->id($member);

        return $this->result($this->dataset($request)->members($this->integration($request), $member, ...$this->pagination($request, $member)), $member);
    }

    public function applications(Request $request, string $run, ?string $application = null): JsonResponse
    {
        $application = $this->id($application);

        return $this->result($this->dataset($request)->applications($this->integration($request), $this->id($run), $application, ...$this->pagination($request, $application)), $application);
    }

    private function id(?string $value): ?int
    {
        if ($value === null) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return $id;
    }

    private function dataset(Request $request): GroupApiDataset
    {
        return $request->attributes->get('groupIntegrationSandbox') ? $this->mock : $this->live;
    }

    private function integration(Request $request): GroupIntegration
    {
        return $request->attributes->get('groupIntegration');
    }

    private function pagination(Request $request, ?int $id): array
    {
        if ($id !== null) {
            return [1, 1];
        }
        $validated = $request->validate([
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:2147483647'],
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,100'],
        ]);

        return [(int) ($validated['page'] ?? 1), (int) ($validated['per_page'] ?? 20)];
    }

    private function result(LengthAwarePaginator $results, ?int $id): JsonResponse
    {
        if ($id !== null) {
            abort_if($results->isEmpty(), 404);

            return response()->json(['data' => $results->items()[0]]);
        }

        return response()->json(['data' => $results->items(), 'meta' => [
            'page' => $results->currentPage(),
            'per_page' => $results->perPage(),
            'total' => $results->total(),
            'last_page' => $results->lastPage(),
        ]]);
    }
}
