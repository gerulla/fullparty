<?php

namespace App\Http\Controllers;

use App\Http\Requests\GroupIntegrationSettingsRequest;
use App\Models\Group;
use App\Models\GroupIntegration;
use App\Services\GroupApi\GroupApiSandbox;
use App\Services\GroupApi\GroupIntegrationSettings;
use App\Services\GroupApi\SandboxActivityCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class GroupIntegrationSettingsController extends Controller
{
    public function index(Request $request, Group $group, GroupApiSandbox $sandbox, SandboxActivityCatalog $catalog): JsonResponse
    {
        abort_unless($group->isOwnedBy($request->user()->id), 403);
        $integrations = GroupIntegration::query()->where('group_id', $group->id)->orderBy('name')->orderBy('id')->get();

        return $this->response([
            'integrations' => $integrations->map(fn (GroupIntegration $integration) => [
                ...$integration->only(['id', 'public_id', 'name', 'mode', 'scopes']),
                'development_key' => $integration->dev_key_hash !== null,
                'production_key' => $integration->prod_key_hash !== null,
                'mock_runs' => $sandbox->selections($integration),
            ]),
            'activities' => $catalog->options(),
            'states' => collect(GroupApiSandbox::STATES)->mapWithKeys(fn (string $status) => [$status => __('groups.activities.statuses.'.$status)]),
            'docs_url' => route('api-docs.index'),
        ]);
    }

    public function store(GroupIntegrationSettingsRequest $request, Group $group, GroupIntegrationSettings $settings): JsonResponse
    {
        return $this->response($settings->create($group, $request->user(), $request->validated('name'), $request->validated('scopes')), 201);
    }

    public function update(GroupIntegrationSettingsRequest $request, Group $group, int $integration, GroupIntegrationSettings $settings): JsonResponse
    {
        return $this->response($settings->configure($group, $request->user(), $integration, $request->validated()));
    }

    public function key(Request $request, Group $group, int $integration, string $environment, GroupIntegrationSettings $settings): JsonResponse
    {
        return $this->response($settings->key($group, $request->user(), $integration, $environment, $request->isMethod('delete')));
    }

    public function destroy(Request $request, Group $group, int $integration, GroupIntegrationSettings $settings): JsonResponse
    {
        $settings->delete($group, $request->user(), $integration);

        return $this->response([]);
    }

    public function addMock(Request $request, Group $group, int $integration, GroupIntegrationSettings $settings): JsonResponse
    {
        abort_unless($group->isOwnedBy($request->user()->id), 403);
        $input = $request->validate([
            'template' => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in(GroupApiSandbox::STATES)],
        ]);

        return $this->response(['id' => $settings->addMockRun($group, $request->user(), $integration, $input['template'], $input['status'])], 201);
    }

    public function removeMock(Request $request, Group $group, int $integration, int $mock, GroupApiSandbox $sandbox): JsonResponse
    {
        abort_unless($sandbox->removeRun($this->owned($request, $group, $integration), $mock), 404);

        return $this->response([]);
    }

    private function owned(Request $request, Group $group, int $id): GroupIntegration
    {
        abort_unless($group->isOwnedBy($request->user()->id), 403);

        return GroupIntegration::query()->where('group_id', $group->id)->findOrFail($id);
    }

    private function response(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status)->header('Cache-Control', 'private, no-store');
    }
}
