<?php

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\GuestAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
});

it('takes signed-in users to their localized homepage without production preview controls', function () {
    app()->instance('env', 'production');
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(['locale' => 'ja'])->followingRedirects()->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('V2/Home')
            ->url('/ja/home')
            ->where('theme_preview_enabled', false)
            ->loadDeferredProps('v2-user', fn (Assert $page) => $page
                ->where('user.id', $user->id)));
});

it('takes visitors to the public run finder in their preferred locale', function () {
    $this->withSession(['locale' => 'de'])->followingRedirects()->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Dashboard/Runs/Index')->url('/de/runs'));
});

it('restricts the homepage to verified, unbanned users without a guest session', function () {
    $this->get('/en/home')->assertRedirect(route('login', ['locale' => 'en']));

    $this->actingAs(User::factory()->unverified()->create())
        ->get('/en/home')->assertRedirect(route('verification.notice', ['locale' => 'en']));

    $this->actingAs(User::factory()->create(['banned_at' => now()]))
        ->get('/en/home')->assertRedirect(route('account.banned', ['locale' => 'en']));
});

it('takes a returning guest home to their own public runs and gates member actions', function () {
    $guest = GuestAccount::create(['name' => 'Guest-abcdefgh', 'token_hash' => hash('sha256', 'returning-browser')]);
    $other = GuestAccount::create(['name' => 'Guest-87654321', 'token_hash' => hash('sha256', 'other-browser')]);
    $runs = Activity::factory()->count(4)->create(['status' => Activity::STATUS_SCHEDULED, 'allow_guest_applications' => true]);
    $runs[1]->update(['starts_at' => now()->subDay(), 'status' => Activity::STATUS_COMPLETE]);
    $runs[2]->update(['is_public' => false]);
    $application = ActivityApplication::factory()->guest()->create(['guest_account_id' => $guest->id, 'activity_id' => $runs[0]->id,
        'status' => ActivityApplication::STATUS_PENDING]);
    foreach ([1, 2, 3] as $index) {
        ActivityApplication::factory()->guest()->create(['guest_account_id' => $index === 3 ? $other->id : $guest->id,
            'activity_id' => $runs[$index]->id, 'selected_character_id' => $application->selected_character_id,
            'applicant_lodestone_id' => $application->applicant_lodestone_id, 'status' => ActivityApplication::STATUS_PENDING]);
    }

    $this->withCookie('fullparty_guest_session', 'returning-browser')->followingRedirects()->get('/')
        ->assertInertia(fn (Assert $page) => $page->component('V2/Home')->where('auth.user', null)
            ->where('guestAccount', $guest->name)->where('groups', [])->where('groupRuns', [])
            ->has('guestUpcoming.items', 1)->where('guestUpcoming.items.0.id', $application->id)
            ->where('guestUpcoming.items.0.href', route('groups.activities.overview', ['group' => $runs[0]->group,
                'activity' => $runs[0], 'view' => 'application', 'application_id' => $application->id], false))
            ->has('guestHistory.items', 1)->where('guestHistory.items.0.run.id', $runs[1]->id));
    $this->get(route('dashboard'), ['X-Inertia-Partial-Component' => 'V2/Home', 'X-Inertia-Partial-Data' => 'upcomingRuns'])
        ->assertInertia(fn (Assert $page) => $page->has('upcomingRuns', 1)
            ->where('upcomingRuns.0.id', $runs[0]->id)->where('upcomingRuns.0.participation_status', 'pending'));
    foreach (['groups.index', 'account.applications', 'account.runs.index', 'settings'] as $route) {
        $this->get(route($route))->assertRedirect(route('login'));
    }
    $this->get(route('groups.dashboard', $runs[0]->group))->assertRedirect(route('login'));
    $application->update(['status' => ActivityApplication::STATUS_WITHDRAWN, 'guest_access_token' => null]);
    $this->get(route('groups.activities.overview', [$runs[0]->group, $runs[0]]))->assertInertia(fn (Assert $page) => $page
        ->where('viewer_participation.application.status', ActivityApplication::STATUS_WITHDRAWN)
        ->where('viewer_participation.application.view_url', null)->missing('viewer_participation.application.guest_access_token'));
});
