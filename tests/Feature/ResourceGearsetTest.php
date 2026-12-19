<?php

use App\Models\Group;
use App\Models\GroupResource;
use App\Models\GroupResourceLibrary;
use App\Models\User;
use App\Services\Groups\Resources\XivGearImportService;
use App\Services\Moderation\ReportContentPreview;
use App\Services\RichText\RichTextDocument;
use App\Support\XivGearSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

const XIVGEAR_PLD_URL = 'https://xivgear.app/sl/9e283c04-39af-4b86-b5b9-22f1f58a18f1';

beforeEach(function () {
    Cache::flush();
    Storage::fake('local');
    Http::preventStrayRequests();
    Http::fake([
        'api.xivgear.app/fulldata*' => Http::response(json_decode(file_get_contents(base_path('tests/Fixtures/xivgear-pld.json')), true)),
        'v2.xivapi.com/api/sheet/Item*' => Http::response(json_decode(file_get_contents(base_path('tests/Fixtures/xivgear-pld-items.json')), true)),
        'v2.xivapi.com/api/asset*' => Http::response("\x89PNG\r\n\x1a\nfixture"),
    ]);
    $this->group = Group::factory()->create();
    $this->group->features()->update(['resource_hub_enabled' => true]);
    GroupResourceLibrary::create(['group_id' => $this->group->id, 'visibility' => 'public']);
    $this->url = route('groups.dashboard.resources.gearsets.import', $this->group);
});

it('imports both real PLD sets including sword shield materia food and localized item names', function () {
    $this->actingAs($this->group->owner)->postJson($this->url, ['url' => XIVGEAR_PLD_URL])->assertOk()
        ->assertJsonCount(2, 'sets')->assertJsonPath('sets.0.index', 0)->assertJsonPath('sets.1.index', 2);
    $result = $this->postJson($this->url, ['url' => XIVGEAR_PLD_URL, 'set_indices' => [0, 2]])->assertOk()->json();
    expect($result['snapshots'])->toHaveCount(2);
    foreach ($result['snapshots'] as $snapshot) {
        expect(XivGearSnapshot::valid($snapshot))->toBeTrue();
        expect($snapshot['items'])->toHaveCount(12);
        expect($snapshot['job'])->toBe('PLD');
        expect($snapshot['gcd'])->toEqual(2.5);
        expect($snapshot['itemLevelSync'])->toBe(710);
        expect($snapshot['food']['id'])->toBe(49240);
        expect($snapshot['items'][0]['slot'])->toBe('Weapon');
        expect($snapshot['items'][1]['slot'])->toBe('OffHand');
        expect($snapshot['items'][1]['id'])->toBe(50053);
        expect($snapshot['items'][0]['materia'])->toHaveCount(5);
        expect($snapshot['items'][0]['names']['ja'])->not->toBe($snapshot['items'][0]['names']['en']);
        Storage::disk('local')->assertExists('xivgear-icons/'.$snapshot['items'][1]['icon'].'.png');
    }
    $count = count(Http::recorded());
    $again = app(XivGearImportService::class)->import(XIVGEAR_PLD_URL, [0, 2]);
    expect($again)->toBe($result);
    Http::assertSentCount($count);
});

it('requires resource management access before contacting external services', function () {
    $this->actingAs(User::factory()->create())->postJson($this->url, ['url' => XIVGEAR_PLD_URL])->assertNotFound();
    $member = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $member->id, 'role' => 'member', 'joined_at' => now()]);
    $this->actingAs($member)->postJson($this->url, ['url' => XIVGEAR_PLD_URL])->assertForbidden();
    Http::assertNothingSent();
});

it('rejects untrusted destinations and malformed links without a request', function () {
    $this->actingAs($this->group->owner)->postJson($this->url, ['url' => 'https://xivgear.app.evil.test'])
        ->assertUnprocessable()->assertJsonValidationErrors('url');
    $this->postJson($this->url, ['url' => 'https://xivgear.app\\@127.0.0.1'])->assertUnprocessable()->assertJsonValidationErrors('url');
    Http::assertNothingSent();
});

it('rejects redirects without following them', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api.xivgear.app/*' => Http::response('', 302, ['Location' => 'https://evil.test'])]);
    $this->actingAs($this->group->owner)->postJson($this->url, ['url' => XIVGEAR_PLD_URL])->assertUnprocessable()->assertJsonValidationErrors('url');
    Http::assertSentCount(1);
});

it('saves and publishes static tabbed snapshots with the editor chosen display', function () {
    $snapshots = app(XivGearImportService::class)->import(XIVGEAR_PLD_URL, [0, 2])['snapshots'];
    $body = ['type' => 'doc', 'content' => [['type' => 'xivGear', 'attrs' => ['display' => 'compact', 'snapshots' => $snapshots]]]];
    $content = ['title' => 'PLD equipment', 'slug' => 'pld-equipment', 'description' => 'Gear recommendations', 'body' => $body, 'tags' => [], 'activity_type_ids' => [], 'access_level' => 'everyone'];
    $id = $this->actingAs($this->group->owner)->postJson(route('groups.dashboard.resources.store', $this->group), ['content' => $content])->assertCreated()->json('data.id');
    $resource = GroupResource::findOrFail($id);
    $url = fn ($operation) => route('groups.dashboard.resources.update', ['group' => $this->group, 'resource' => $resource, 'operation' => $operation]);
    $lease = $this->postJson($url('acquire'), ['version' => $resource->version])->assertOk()->json('data');
    $saved = $this->postJson($url('save'), ['version' => $lease['version'], 'editing_token' => $lease['editing_token'], 'content' => $content, 'summary' => 'Added gearsets'])->assertOk()->json('data');
    $this->postJson($url('publish'), ['version' => $saved['version'], 'editing_token' => $lease['editing_token']])->assertOk();
    $count = count(Http::recorded());
    $this->getJson(route('public-resources.show', ['group' => $this->group, 'slug' => $resource->uuid]))->assertOk()->assertJsonPath('data.body', $body);
    $html = app(RichTextDocument::class)->html($body, resourceBlocks: true);
    expect($html)->toContain('2.50', 'XIVGear');
    $preview = app(ReportContentPreview::class)->build(['content' => ['body' => $body]]);
    expect($preview['html'])->toContain('2.50');
    Http::assertSentCount($count);
});

it('validates gear blocks and refuses unsafe snapshot URLs and invalid display modes', function () {
    $snapshot = app(XivGearImportService::class)->import(XIVGEAR_PLD_URL, [0])['snapshots'][0];
    $documents = app(RichTextDocument::class);
    $node = ['type' => 'xivGear', 'attrs' => ['display' => 'expanded', 'snapshots' => [$snapshot]]];
    $wrap = fn ($node) => ['type' => 'doc', 'content' => [$node]];
    expect(fn () => $documents->validate($wrap($node)))->toThrow(ValidationException::class);
    foreach ([['display', 'responsive'], ['snapshots', []], ['snapshots', [array_replace($snapshot, ['sourceUrl' => 'javascript:alert(1)'])]], ['snapshots', [array_replace_recursive($snapshot, ['items' => [0 => ['icon' => '../../secret']]])]]] as [$key, $value]) {
        $bad = $node;
        $bad['attrs'][$key] = $value;
        expect(fn () => $documents->validate($wrap($bad), resourceBlocks: true))->toThrow(ValidationException::class);
    }
    $snapshot['name'] = '<script>alert(1)</script>';
    $document = $wrap(['type' => 'xivGear', 'attrs' => ['display' => 'expanded', 'snapshots' => [$snapshot]]]);
    expect($documents->html($document, resourceBlocks: true))->toContain('&lt;script&gt;')->not->toContain('<script>');
});
