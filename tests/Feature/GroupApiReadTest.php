<?php

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivityType;
use App\Models\Character;
use App\Models\DiscordUserIntegration;
use App\Models\Group;
use App\Models\GroupIntegration;
use App\Models\GroupResource;
use App\Models\GroupResourceImage;
use App\Models\GroupResourceLibrary;
use App\Services\GroupApi\GroupApiSandbox;
use App\Support\ActivityCompositionPresets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\OpenApiContract;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['database.connections.group_api_sandbox.database' => ':memory:']);
    $this->group = Group::factory()->create();
    $this->devKey = GroupIntegration::mintKey('development');
    $this->prodKey = GroupIntegration::mintKey('production');
    $this->integration = GroupIntegration::create([
        'group_id' => $this->group->id, 'name' => 'Roster spreadsheet', 'mode' => 'production',
        'scopes' => GroupIntegration::SCOPES, 'dev_key_hash' => hash('sha256', $this->devKey), 'prod_key_hash' => hash('sha256', $this->prodKey),
    ]);
    $this->api = 'http://'.config('integration_api.docs_host').'/api/group/v1';
    $this->getGroupApi = fn (string $path, ?string $key = null) => $this->getJson($this->api.$path, ['Authorization' => 'Bearer '.($key ?? $this->prodKey)]);
});

it('bounds all live reads by group, run, scope and publication and exports only application answers and active placement', function () {
    $run = Activity::factory()->create(['group_id' => $this->group->id, 'status' => Activity::STATUS_SCHEDULED]);
    $draft = Activity::factory()->create(['group_id' => $this->group->id, 'status' => Activity::STATUS_DRAFT]);
    $other = Activity::factory()->create(['status' => Activity::STATUS_SCHEDULED]);
    $application = ActivityApplication::factory()->create(['activity_id' => $run->id, 'notes' => 'Private note', 'guest_access_token' => 'private-token']);
    $application->answers()->updateOrCreate(['question_key' => 'custom_text'], [
        'question_label' => ['en' => 'Test question'], 'question_type' => 'text', 'source' => null, 'value' => 'A group answer',
    ]);
    $read = $this->getGroupApi;
    $read('/runs', 'invalid')->assertUnauthorized();
    $read('/runs?per_page=101')->assertUnprocessable();
    $read('/runs/1234567890123456789012345')->assertNotFound();
    $read('/runs')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $run->id)->assertJsonPath('meta.total', 1);
    $read('/runs/'.$draft->id)->assertNotFound();
    $read('/runs/'.$other->id.'/applications')->assertNotFound();
    $read('/runs/'.$draft->id.'/applications/'.$application->id)->assertNotFound();
    $detail = $read('/runs/'.$run->id.'/applications/'.$application->id)->assertOk()
        ->assertJsonPath('data.id', $application->id)->assertJsonPath('data.placement', null)->assertJsonFragment(['value' => 'A group answer'])
        ->assertJsonMissingPath('data.notes')->assertJsonMissingPath('data.guest_access_token')->assertJsonMissingPath('data.user_id');
    $doc = json_decode(file_get_contents(resource_path('openapi/group.json')), true, flags: JSON_THROW_ON_ERROR);
    OpenApiContract::assertMatches(json_decode($detail->getContent()), $doc['paths']['/api/group/v1/runs/{run}/applications/{application}']['get']['responses']['200']['content']['application/json']['schema'], $doc);

    $this->integration->update(['scopes' => ['runs:read']]);
    $read('/members')->assertForbidden();
    $read('/runs/'.$run->id.'/applications')->assertForbidden();
    $read('/runs/'.$run->id)->assertOk();
    $this->integration->update(['mode' => 'development']);
    $read('/runs')->assertUnauthorized();
});

it('serves published staff resources, commands and their images only within the issuing group and permission', function () {
    $read = $this->getGroupApi;
    $this->group->features()->update(['resource_hub_enabled' => true]);
    GroupResourceLibrary::updateOrCreate(['group_id' => $this->group->id], ['visibility' => 'private']);
    $resource = GroupResource::factory()->create(['group_id' => $this->group->id, 'access_level' => 'admin', 'working_copy' => ['title' => 'Unreleased title']]);
    $disk = Storage::fake(config('group_resources.disk'));
    $image = GroupResourceImage::create(['group_id' => $this->group->id, 'uuid' => (string) Str::uuid(), 'path' => 'map.png',
        'width' => 1, 'height' => 1, 'size_bytes' => 3, 'mime_type' => 'image/png']);
    $disk->put('map.png', 'map');
    $embed = ['title' => 'Strategy map', 'image' => ['asset_id' => $image->uuid]];
    $revision = $resource->revisions()->create(['state' => 'published', 'summary' => 'First release', 'editor' => ['name' => 'Host'], 'snapshot' => [
        'title' => 'Officer guide', 'slug' => $resource->slug, 'access_level' => 'admin', 'body_text' => 'Published notes',
        'commands' => [['name' => 'map', 'enabled' => true, 'embed' => $embed], ['name' => 'old', 'enabled' => false, 'embed' => ['title' => 'Old']]],
    ]]);
    $resource->update(['status' => 'published', 'published_revision_id' => $revision->id, 'published_at' => now()]);
    foreach ($revision->snapshot['commands'] as $command) {
        $resource->commands()->create(['group_id' => $this->group->id] + $command);
    }

    $path = '/resources/'.$resource->id;
    $imagePath = $path.'/assets/'.$image->uuid;
    $listed = collect($read('/resources')->assertOk()->json('data'))->firstWhere('id', $resource->id);
    expect($listed)->toMatchArray(['title' => 'Officer guide', 'access_level' => 'admin'])->not->toHaveKey('body');
    $read($path)->assertOk()->assertJsonPath('data.access_level', 'admin')->assertJsonPath('data.body_text', 'Published notes')->assertJsonPath('data.public_url', null)
        ->assertJsonPath('data.commands', ['map'])->assertJsonPath('data.assets.0.id', $image->uuid)->assertDontSee('Unreleased title');
    $listedCommands = collect($read('/resource-commands')->assertOk()->json('data'))->where('resource_id', $resource->id);
    expect($listedCommands->pluck('command_name')->all())->toBe(['map'])->and($listedCommands->first()['access_level'])->toBe('admin');
    $read('/resource-commands/MAP')->assertOk()->assertJsonPath('data.access_level', 'admin')->assertJsonPath('data.resource_id', $resource->id)
        ->assertJsonPath('data.embed.image.url', 'attachment://'.$image->uuid.'.png')->assertJsonPath('data.assets.0.url', $this->api.$imagePath);
    $read('/resource-commands/old')->assertNotFound();
    $read($imagePath)->assertOk()->assertHeader('X-FullParty-Access-Level', 'admin');
    $other = GroupResource::factory()->create(['status' => 'published']);
    $otherRevision = $other->revisions()->create(['state' => 'published', 'editor' => [], 'summary' => 'Published', 'snapshot' => ['title' => 'Other group']]);
    $other->update(['published_revision_id' => $otherRevision->id]);
    $read('/resources/'.$other->id)->assertNotFound();
    $read($path.'/assets/'.Str::uuid())->assertNotFound();
    $image->update(['moderation_hidden_at' => now()]);
    $read($imagePath)->assertNotFound();
    $read('/resource-commands/map')->assertOk()->assertJsonCount(0, 'data.assets')->assertJsonMissingPath('data.embed.image');
    $resource->update(['moderation_hidden_at' => now()]);
    $read($path)->assertNotFound();
    $read('/resource-commands/map')->assertNotFound();
    $resource->update(['moderation_hidden_at' => null, 'status' => 'archived']);
    expect(array_column($read('/resources')->assertOk()->json('data'), 'id'))->not->toContain($resource->id);
    $resource->update(['status' => 'draft']);
    $read($path)->assertNotFound();
    $this->group->features()->update(['resource_hub_enabled' => false]);
    $read('/resources')->assertNotFound();
    $this->integration->update(['scopes' => ['group:read']]);
    $read('/resources')->assertForbidden();
    $read('/resource-commands/map')->assertForbidden();
    $read($imagePath)->assertForbidden();
});

it('serves fictional resources for all audiences and agrees with the published resource API contract', function () {
    $read = fn ($path) => ($this->getGroupApi)($path, $this->devKey);
    $doc = json_decode(file_get_contents(resource_path('openapi/group.json')), true, flags: JSON_THROW_ON_ERROR);
    $list = $read('/resources')->assertOk();
    expect(array_column($list->json('data'), 'access_level'))->toBe(['everyone', 'moderator', 'admin']);
    $page = $read('/resources?page=2&per_page=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 2);
    $command = $read('/resource-commands/meet')->assertOk();
    foreach ([
        '/resources' => $page,
        '/resources/{resource}' => $read('/resources/1')->assertOk(),
        '/resource-commands' => $read('/resource-commands')->assertOk(),
        '/resource-commands/{command}' => $command,
    ] as $route => $response) {
        $schema = $doc['paths']['/api/group/v1'.$route]['get']['responses']['200']['content']['application/json']['schema'];
        OpenApiContract::assertMatches(json_decode($response->getContent()), $schema, $doc);
    }
    $asset = $command->json('data.assets.0');
    $read('/resources/1/assets/'.$asset['id'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $read('/resources/2/assets/'.$asset['id'])->assertNotFound();
    $read('/resource-commands/missing')->assertNotFound();
    $read('/resources?per_page=101')->assertUnprocessable();
});

it('shares Discord identity only with each consented production integration and includes unverified linked characters', function () {
    $owner = $this->group->owner;
    $membership = $this->group->memberships()->where('user_id', $owner->id)->firstOrFail();
    $outsider = Group::factory()->create()->memberships()->firstOrFail();
    $char = Character::factory()->create(['user_id' => $owner->id, 'is_primary' => true, 'verified_at' => null]);
    $discord = DiscordUserIntegration::create(['user_id' => $owner->id, 'discord_user_id' => '91234567890123', 'username' => 'starlight', 'global_name' => 'Star', 'user_app_installed_at' => now()]);
    $other = GroupIntegration::create(['name' => 'Other', 'group_id' => $this->group->id, 'mode' => 'production', 'scopes' => GroupIntegration::SCOPES]);
    $decision = ['user_id' => $owner->id, 'granted' => true, 'wording_version' => '1', 'decided_at' => now()];
    $other->consents()->create($decision);
    $read = $this->getGroupApi;
    $path = '/members/'.$membership->id;
    $read($path)->assertOk()->assertJsonPath('data.discord', null)->assertJsonPath('data.characters.0.name', $char->name)
        ->assertJsonPath('data.characters.0.verified', false)->assertJsonMissingPath('data.email');
    $read('/members/'.$outsider->id)->assertNotFound();
    $grant = $this->integration->consents()->create($decision);
    $read($path)->assertOk()->assertJsonPath('data.discord', ['id' => '91234567890123', 'username' => 'starlight', 'display_name' => 'Star']);
    $read('/members', $this->devKey)->assertOk()->assertJsonPath('data.0.discord', null);
    $grant->update(['granted' => false]);
    $read($path)->assertOk()->assertJsonPath('data.discord', null);
    $grant->update(['granted' => true]);
    $discord->update(['revoked_at' => now()]);
    $read($path)->assertOk()->assertJsonPath('data.discord', null);
    $membership->delete();
    $read($path)->assertNotFound();
});

it('keeps stable mock runs and placements in a separate SQLite store for each named integration', function () {
    $sandbox = app(GroupApiSandbox::class);
    $questions = [
        ['key' => 'classes', 'type' => 'multi_select', 'source' => 'character_classes', 'required' => true],
        ['key' => 'phantoms', 'type' => 'multi_select', 'source' => 'phantom_jobs', 'required' => true],
        ['key' => 'positions', 'type' => 'multi_select', 'source' => 'raid_positions', 'required' => true],
        ['key' => 'language', 'type' => 'single_select', 'source' => 'static_options', 'options' => [['value' => 'en', 'label' => ['en' => 'English']]], 'required' => true],
        ['key' => 'suns', 'type' => 'number', 'integer_range' => [0, 10], 'required' => false],
        ['key' => 'standby', 'type' => 'boolean', 'required' => true],
        ['key' => 'loadouts', 'type' => 'holster_pair_list', 'source' => 'bozja_holsters', 'required' => true],
        ['key' => 'experience', 'type' => 'textarea', 'required' => true],
        ['key' => 'practice_link', 'type' => 'url', 'required' => true],
        ['key' => 'availability', 'type' => 'text', 'required' => true],
    ];
    $type = ActivityType::factory()->withPublishedVersion()->create([
        'draft_name' => ['en' => 'Sandbox encounter'],
        'draft_application_schema' => array_map(fn ($q) => $q + ['label' => ['en' => ucfirst($q['key']), 'de' => 'Beispiel']], $questions),
        'draft_layout_schema' => ['groups' => array_map(fn ($party) => [
            'key' => 'party-'.$party, 'size' => 8, 'composition_hints' => ActivityCompositionPresets::compositionHintsForKey('tthhdddd'),
        ], range('a', 'f'))],
        'draft_slot_schema' => [
            ['key' => 'class', 'type' => 'single_select', 'source' => 'character_classes'],
            ['key' => 'phantom_job', 'type' => 'single_select', 'source' => 'phantom_jobs'],
            ['key' => 'raid_position', 'type' => 'single_select', 'source' => 'raid_positions'],
            ['key' => 'holster', 'type' => 'holster_pair', 'source' => 'bozja_holsters'],
        ],
    ]);
    $type->currentPublishedVersion->update(['bench_size' => 8]);
    $run = $sandbox->addRun($this->integration, $type->slug, Activity::STATUS_ASSIGNED);
    $other = GroupIntegration::create(['name' => 'Other', 'group_id' => $this->group->id, 'scopes' => ['runs:read']]);
    $otherRun = $sandbox->addRun($other, $type->slug, Activity::STATUS_SCHEDULED);
    $type->update(['is_active' => false]);
    $read = $this->getGroupApi;
    $read('/group', $this->devKey)->assertOk()->assertJsonPath('data.name', 'Starlight Expedition');
    $read('/runs', $this->devKey)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $run)
        ->assertJsonPath('data.0.title', 'Sandbox encounter')->assertJsonPath('data.0.activity_type', $type->slug);
    $read('/runs/'.$otherRun, $this->devKey)->assertNotFound();
    $path = '/runs/'.$run.'/applications';
    $records = collect($read($path.'?per_page=100', $this->devKey)->assertOk()->json('data'));
    $row = $read($path.'?per_page=1&page=2', $this->devKey)->assertOk()->assertJsonPath('meta.total', $records->count())->json('data.0');
    expect($row)->toBe($records[1]);
    $read($path.'/'.$row['id'], $this->devKey)->assertOk()->assertJsonPath('data', $row);
    $placements = $records->pluck('placement')->filter();
    expect($placements->where('kind', 'roster')->pluck('party')->unique()->values()->all())->toBe(['party-a', 'party-b', 'party-c', 'party-d', 'party-e', 'party-f'])
        ->and($placements->where('kind', 'bench')->count())->toBeBetween(1, 8)
        ->and($placements->where('kind', 'fill_in')->count())->toBe(1)
        ->and($placements->unique('slot_id')->count())->toBe($placements->count())
        ->and($records->unique('character.lodestone_id')->count())->toBe($records->count());
    foreach ($records as $record) {
        $answers = collect($record['answers'])->keyBy('key');
        expect($answers->keys()->all())->toBe(array_column($questions, 'key'))
            ->and($answers->except('suns')->every(fn ($answer) => filled($answer['value']) && $answer['label']['de'] === 'Beispiel'))->toBeTrue();
        $fields = collect($record['placement']['fields'] ?? [])->pluck('value', 'key');
        if ($fields->isNotEmpty()) {
            expect($answers['classes']['value'])->toContain((string) $fields['class']['id'])
                ->and($answers['positions']['value'])->toContain($fields['raid_position']['key'])
                ->and($answers['phantoms']['value'])->toContain((string) $fields['phantom_job']['id'])
                ->and($answers['loadouts']['value'][0]['prepop_id'])->toBe($fields['holster']['prepop_id']);
        }
    }
    $suns = $records->map(fn ($record) => collect($record['answers'])->firstWhere('key', 'suns')['value']);
    expect($suns)->toContain(null, 0)->and($suns->every(fn ($value) => $value === null || (is_int($value) && $value >= 0 && $value <= 10)))->toBeTrue();
    $legacy = $sandbox->runs($this->integration)->insertGetId([
        'integration_id' => $this->integration->id, 'template' => 'chaotic', 'version' => 1,
        'status' => 'scheduled', 'seed' => 42, 'starts_at' => '2026-01-01 19:00:00',
    ]);
    $read('/runs/'.$legacy, $this->devKey)->assertOk()->assertJsonPath('data.activity_type', 'cloud-of-darkness-chaotic');
    expect(collect($sandbox->selections($this->integration))->firstWhere('id', $legacy)['counts'])
        ->toBe(['applications' => 4, 'assigned' => 0, 'fill_ins' => 0, 'bench' => 0]);
    $this->assertDatabaseCount('activities', 0);
    $this->assertDatabaseCount('activity_applications', 0);
    expect($sandbox->removeRun($this->integration, $otherRun))->toBeFalse();
    $other->delete();
    $sandbox->pruneOrphanedRuns();
    expect($sandbox->runs($other)->exists())->toBeFalse()
        ->and($sandbox->runs($this->integration)->where('id', $run)->exists())->toBeTrue();
});

it('matches placed, waiting and cancelled applications to the selected sandbox run state', function () {
    $type = ActivityType::factory()->withPublishedVersion()->create();
    $sandbox = app(GroupApiSandbox::class);
    $read = $this->getGroupApi;
    $applications = function (string $status) use ($type, $sandbox, $read) {
        $id = $sandbox->addRun($this->integration, $type->slug, $status);

        $records = collect($read('/runs/'.$id.'/applications?per_page=100', $this->devKey)->assertOk()->json('data'));
        $summary = collect($sandbox->selections($this->integration))->firstWhere('id', $id);
        expect($summary['counts'])->toBe([
            'applications' => $records->count(),
            'assigned' => $records->where('placement.kind', 'roster')->count(),
            'fill_ins' => $records->where('placement.kind', 'fill_in')->count(),
            'bench' => $records->where('placement.kind', 'bench')->count(),
        ]);

        return $records;
    };
    $scheduled = $applications(Activity::STATUS_SCHEDULED);
    expect($scheduled->where('status', 'pending')->count())->toBeGreaterThan($scheduled->where('status', 'assigned')->count());
    $complete = $applications(Activity::STATUS_COMPLETE);
    expect($complete->where('placement.kind', 'roster')->pluck('placement.position')->all())->toBe(range(1, 8));
    $cancelled = $applications(Activity::STATUS_CANCELLED);
    expect($cancelled->pluck('placement')->filter())->toBeEmpty()
        ->and($cancelled->pluck('status')->unique()->values()->all())->toBe(['cancelled', 'declined', 'withdrawn']);
});
