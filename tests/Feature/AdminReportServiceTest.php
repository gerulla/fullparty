<?php

use App\Jobs\SendDiscordAdminReportJob;
use App\Models\IntegrationClient;
use App\Models\NotificationEvent;
use App\Models\User;
use App\Services\FFLogs\FFLogsClient;
use App\Services\Integrations\IntegrationWebhookDispatcher;
use App\Services\Notifications\AdminReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('services.admin_reports.enabled', true);
    config()->set('app.locale', 'en');
    config()->set('services.ff_logs.client_id', 'client-id');
    config()->set('services.ff_logs.client_secret', 'client-secret');
    config()->set('services.ff_logs.token_url', 'https://fflogs.test/oauth/token');
    config()->set('services.ff_logs.graphql_url', 'https://fflogs.test/graphql');
    Cache::flush();
    Queue::fake();
    Http::preventStrayRequests();
});

it('sends signed admin reports only to active bots with the capability enabled', function () {
    IntegrationClient::factory()->create(['status' => IntegrationClient::STATUS_PAUSED]);
    IntegrationClient::factory()->create(['status' => IntegrationClient::STATUS_REVOKED]);
    IntegrationClient::factory()->create(['allowed_events' => [IntegrationClient::EVENT_DISCORD_NOTIFICATION_DELIVERY]]);
    IntegrationClient::factory()->create(['outbound_events_url' => null]);

    $client = IntegrationClient::factory()->create(['webhook_signing_secret' => 'test-secret']);
    Http::fake([$client->outbound_events_url => Http::response(['ok' => true])]);

    $result = (new SendDiscordAdminReportJob('Run cleanup failed', 'Run 123 could not be cleaned up.', 'error'))
        ->handle(app(IntegrationWebhookDispatcher::class));

    expect($result['sent'])->toBe(1);
    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) {
        $timestamp = $request->header('X-FullParty-Timestamp')[0];

        return $request['event'] === 'discord.admin.report'
            && $request['data'] === ['title' => 'Run cleanup failed', 'message' => 'Run 123 could not be cleaned up.', 'severity' => 'error']
            && $request->header('X-FullParty-Signature')[0] === 'sha256='.hash_hmac('sha256', $timestamp.'.'.$request->body(), 'test-secret');
    });
});

it('retains an in-app alert without recursively reporting a failed admin report', function () {
    User::factory()->create(['is_admin' => true]);
    $client = IntegrationClient::factory()->create();
    Http::fake([$client->outbound_events_url => Http::response(['error' => 'Unavailable'], 503)]);

    $result = (new SendDiscordAdminReportJob('Test', 'Test'))->handle(app(IntegrationWebhookDispatcher::class));
    expect($result['failed'])->toBe(1)
        ->and(NotificationEvent::query()->where('type', 'integration.event_delivery_failed')->count())->toBe(1);
    Queue::assertNotPushed(SendDiscordAdminReportJob::class);
    Http::assertSentCount(2);
});

it('does not report recovered authentication failures', function () {
    Cache::put('fflogs:client_credentials_token', 'old-token');
    Http::fake([
        'https://fflogs.test/oauth/token' => Http::response(['access_token' => 'new-token', 'expires_in' => 3600]),
        'https://fflogs.test/graphql' => Http::sequence()->pushStatus(401)->push(['data' => []]),
    ]);
    app(FFLogsClient::class)->query(['query' => '{ rateLimitData { limitPerHour } }']);
    Queue::assertNotPushed(SendDiscordAdminReportJob::class);
});

it('reports failed authentication recovery once without leaking tokens', function () {
    Cache::put('fflogs:client_credentials_token', 'old-secret-token');
    Http::fake([
        'https://fflogs.test/oauth/token' => Http::response(['access_token' => 'new-secret-token', 'expires_in' => 3600]),
        'https://fflogs.test/graphql' => Http::response(['error' => 'new-secret-token client-secret'], 401),
    ]);
    app(FFLogsClient::class)->query(['query' => '{ rateLimitData { limitPerHour } }']);
    Queue::assertPushed(SendDiscordAdminReportJob::class, 1);
    Queue::assertPushed(SendDiscordAdminReportJob::class, fn ($job) => $job->title === 'FF Logs authentication failed'
        && ! str_contains(serialize($job), 'secret'));
});

it('does not interrupt callers when queueing fails and releases the incident for retry', function () {
    Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Queue unavailable'));
    Bus::shouldReceive('dispatch')->once()->andReturn(null);
    $reports = app(AdminReportService::class);
    expect($reports->report('queue-test', 'admin_reports.test_title', 'admin_reports.test_message'))->toBeFalse()
        ->and($reports->report('queue-test', 'admin_reports.test_title', 'admin_reports.test_message'))->toBeTrue();
    Http::assertNothingSent();
});

it('reports token endpoint failures through the health check without exposing credentials', function () {
    Http::fake(['https://fflogs.test/oauth/token' => Http::response(['error' => 'PRIVATE'], 401)]);
    $this->artisan('fflogs:check-health')->assertFailed();
    $this->artisan('fflogs:check-health')->assertFailed();
    Http::assertSentCount(1);
    Queue::assertPushed(SendDiscordAdminReportJob::class, 1);
    Queue::assertPushed(SendDiscordAdminReportJob::class, fn ($job) => $job->title === 'FF Logs authentication failed'
        && ! str_contains($job->message, 'PRIVATE'));
});

it('keeps admin reports disabled when configured off', function () {
    config()->set('services.admin_reports.enabled', false);
    $this->artisan('admin:report-test')->expectsOutput(__('admin_reports.test_disabled'))->assertFailed();
    expect(app(AdminReportService::class)->report('test', 'admin_reports.test_title', 'admin_reports.test_message'))->toBeFalse();
    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

it('detects a nearly exhausted api budget during the scheduled health check', function () {
    Cache::put('fflogs:client_credentials_token', 'token');
    Http::fake(['https://fflogs.test/graphql' => Http::response(['data' => ['rateLimitData' => [
        'limitPerHour' => 9000, 'pointsSpentThisHour' => 8100, 'pointsResetIn' => 600,
    ]]])]);
    $this->artisan('fflogs:check-health')->assertSuccessful();
    Queue::assertPushed(SendDiscordAdminReportJob::class, fn ($job) => $job->severity === 'warning' && str_contains($job->message, '8100'));
});
