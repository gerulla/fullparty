<?php

use App\Models\ActivityType;
use App\Models\SiteEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->draft = [
        'slug' => 'towers',
        'translations' => ['en' => ['title' => 'Towers']],
        'group_mode' => 'opt_in',
        'public_only' => true,
        'allow_external' => false,
        'require_tag' => true,
    ];
});

it('keeps event drafts and artwork private and checks the deployed page before publishing', function () {
    $disk = Storage::fake('local');
    $viewer = User::factory()->create();
    $this->actingAs($viewer)->postJson(route('admin.events.store'), $this->draft)->assertForbidden();
    $this->actingAs($this->admin)->post(route('admin.events.store'), [
        ...$this->draft, 'published_at' => now(),
        'images' => [['key' => 'banner', 'file' => UploadedFile::fake()->image('banner.png')]],
    ])->assertRedirect();

    $event = SiteEvent::sole();
    $publish = route('admin.events.transition', ['siteEvent' => $event, 'action' => 'publish']);
    $url = route('events.show', ['siteEvent' => $event->slug]);
    $banner = $event->imageUrls()['banner'];
    $this->get($banner)->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->postJson($publish, ['revision' => 1])->assertJsonValidationErrors(['page_key', 'starts_at', 'activity_type_ids']);
    $this->actingAs($viewer)->get($url)->assertNotFound();
    $this->get($banner)->assertNotFound();
    $this->postJson($publish, ['revision' => 1])->assertForbidden();

    $activity = ActivityType::factory()->withPublishedVersion()->create();
    $pages = Storage::fake('event-pages');
    app()->instance('path.resources', $pages->path(''));
    config(['site_events.pages' => ['tower' => 'Events/Tower/Index']]);
    $data = [
        ...$this->draft, 'revision' => 1, 'page_key' => 'tower',
        'starts_at' => '2027-01-01T00:00', 'ends_at' => '2027-02-01T00:00',
        'activity_type_ids' => [$activity->id],
        'tracking_sets' => [['key' => 'participation', 'stat' => 'runs_joined', 'rank_by' => 'player']],
        'images' => [['key' => 'banner', 'source' => 'banner']],
    ];
    $this->actingAs($this->admin)->putJson(route('admin.events.update', $event), $data)->assertJsonValidationErrors('page_key');
    $pages->put('js/Pages/Events/Tower/Index.vue', '<template/>');
    $this->put(route('admin.events.update', $event), $data)->assertRedirect();
    $this->postJson($publish, ['revision' => 1])->assertJsonValidationErrors('revision');
    $this->post($publish, ['revision' => 2])->assertRedirect();
    $this->actingAs($viewer)->get($url)->assertInertia(fn (Assert $page) => $page
        ->component('Events/Tower/Index', false)
        ->where('event.tracking_sets.participation.stat', 'runs_joined')
        ->missing('event.group_ids'));
    $this->get($banner)->assertOk();
    $this->actingAs($this->admin)->post(route('admin.events.transition', [
        'siteEvent' => $event, 'action' => 'unpublish',
    ]), ['revision' => 3])->assertRedirect();
    $this->get($url)->assertNotFound();
    $this->delete(route('admin.events.destroy', $event), ['revision' => 4])->assertRedirect();
    $disk->assertMissing($event->images['banner']);
    $this->assertDatabaseMissing('site_events', ['id' => $event->id]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'admin.events.published', 'actor_user_id' => $this->admin->id]);
});

it('validates leaderboard keys, rankings and milestones against eligible activities', function () {
    $activity = ActivityType::factory()->withPublishedVersion()->create([
        'draft_prog_points' => [['key' => 'magitaur', 'label' => ['en' => 'Magitaur']]],
    ]);
    $set = ['key' => 'blood', 'stat' => 'milestone_kills', 'rank_by' => 'character',
        'activity_type_id' => $activity->id, 'milestone_key' => 'magitaur'];
    $data = [...$this->draft, 'activity_type_ids' => [$activity->id]];
    $this->actingAs($this->admin)->postJson(route('admin.events.store'), [
        ...$data, 'translations' => ['en' => ['title' => '']],
        'tracking_sets' => [$set, $set],
    ])->assertJsonValidationErrors(['translations.en.title', 'tracking_sets.1.key']);
    $this->postJson(route('admin.events.store'), [
        ...$data, 'tracking_sets' => [
            [...$set, 'milestone_key' => 'index'],
            ['key' => 'players', 'stat' => 'runs_joined', 'rank_by' => 'group'],
        ],
    ])->assertJsonValidationErrors(['tracking_sets.0.milestone_key', 'tracking_sets.1.rank_by']);
    $this->post(route('admin.events.store'), [...$data, 'tracking_sets' => [$set]])->assertRedirect();
    $event = SiteEvent::sole();
    $this->get(route('admin.events.edit', $event))->assertInertia(fn (Assert $page) => $page
        ->where('event.tracking_sets.0.milestone_key', 'magitaur')->where('event.revision', 1));
});
