<?php

use App\Jobs\SendDiscordAdminReportJob;
use App\Models\IntegrationClient;
use App\Services\FFLogs\FFLogsClient;
use App\Services\Integrations\IntegrationHealthcheckService;
use App\Services\Integrations\IntegrationWebhookDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('services.admin_reports.enabled', true);
    config()->set('app.locale', 'en');
    config()->set('app.url', 'https://fullparty.test');
    config()->set('services.ff_logs.client_id', 'client-id');
    config()->set('services.ff_logs.client_secret', 'client-secret');
    config()->set('services.ff_logs.token_url', 'https://fflogs.test/oauth/token');
    config()->set('services.ff_logs.graphql_url', 'https://fflogs.test/graphql');
    Cache::flush();
    Queue::fake();
    Http::preventStrayRequests();
});

it('includes component metrics and diagnostic metadata in localized bot health alerts', function () {
    config()->set('app.locale', 'ja');
    $client = IntegrationClient::factory()->create([
        'name' => 'Community bot',
        'last_healthcheck_ok_at' => '2026-10-08 17:00:00',
    ]);
    Http::fake([$client->healthcheck_url => Http::response([
        'status' => 'degraded',
        'secret' => 'PRIVATE',
        'checks' => [
            'discord' => ['status' => 'healthy', 'ready' => true, 'ping_ms' => 42],
            'recent_failures' => ['status' => 'degraded', 'warnCount' => 4, 'errorCount' => 2, 'ignoredCount' => 3, 'lastFailureAt' => '2026-10-08T18:00:00Z'],
            'queue' => ['status' => 'unhealthy', 'queued' => 12, 'failedLastWindow' => 6, 'stuckProcessing' => 2, 'message' => 'PRIVATE', 'token' => 'PRIVATE', 'processing' => ['PRIVATE']],
        ],
    ], 200)]);

    app(IntegrationHealthcheckService::class)->check($client);
    app(IntegrationHealthcheckService::class)->check($client);

    Queue::assertPushed(SendDiscordAdminReportJob::class, 1);
    Queue::assertPushed(SendDiscordAdminReportJob::class, function ($job) use ($client) {
        expect($job->message)->toContain('Community bot', (string) $client->id, 'Discord', 'Recent Failures', 'Queue', '42', '12', '2026-10-08T18:00:00Z', '2026-10-08T17:00:00', '200', 'https://fullparty.test/')
            ->toContain(__('admin_reports.health_metrics.stuckProcessing', [], 'ja').': 2')
            ->toContain(__('admin_reports.details.duration_ms', [], 'ja'))
            ->not->toContain('PRIVATE', 'admin_reports.', ':client', ':status', ':id');
        expect(strpos($job->message, 'Queue'))->toBeLessThan(strpos($job->message, 'Discord'));

        return $job->severity === 'warning';
    });
});

it('includes transport failure codes without leaking exception URLs or request credentials', function () {
    $client = IntegrationClient::factory()->create();
    Http::fake([$client->healthcheck_url => Http::failedConnection('cURL error 28: timeout for https://user:PRIVATE@bot.test/?token=PRIVATE')]);
    app(IntegrationHealthcheckService::class)->check($client);

    Queue::assertPushed(SendDiscordAdminReportJob::class, function ($job) {
        expect($job->message)->toContain('cURL code: 28', 'timed out', 'ConnectionException')->not->toContain('PRIVATE', '?token=', 'user:');

        return true;
    });
    expect($client->fresh()->last_healthcheck_error)->not->toContain('PRIVATE');
});

it('explains blocked HTTPS checks in health history and admin alerts without exposing the endpoint', function () {
    $this->app['env'] = 'production';
    $client = IntegrationClient::factory()->create(['healthcheck_url' => 'http://user:PRIVATE@bot.test/health?token=PRIVATE']);

    app(IntegrationHealthcheckService::class)->check($client);

    $reason = __('admin_reports.reasons.https_required', [], 'en');
    expect($client->fresh()->last_healthcheck_error)->toBe($reason)->toContain('HTTPS');
    expect($client->healthChecks()->sole()->error)->toBe($reason);
    Queue::assertPushed(SendDiscordAdminReportJob::class, function ($job) use ($reason) {
        expect($job->message)->toContain($reason)->not->toContain('PRIVATE', 'user:', '?token=', 'admin_reports.');

        return $job->severity === 'error';
    });
    Http::assertNothingSent();
});

it('includes failed webhook status and delivery reference without temporary participant data', function () {
    $client = IntegrationClient::factory()->create();
    Http::fake([$client->outbound_events_url => Http::response(['error' => 'PRIVATE discord-user-123'], 503)]);
    app(IntegrationWebhookDispatcher::class)->dispatchDiscordBotEvent(IntegrationClient::EVENT_DISCORD_GUILD_RUN_PARTICIPANT_SYNC, ['discord_user_id' => 'discord-user-123']);

    Queue::assertPushed(SendDiscordAdminReportJob::class, function ($job) {
        expect($job->message)->toContain('HTTP status: 503', 'Delivery ID:', IntegrationClient::EVENT_DISCORD_GUILD_RUN_PARTICIPANT_SYNC)
            ->not->toContain('PRIVATE', 'discord-user-123');

        return true;
    });
});

it('includes upstream rate-limit retry timing and request references', function () {
    Cache::put('fflogs:client_credentials_token', 'PRIVATE');
    Http::fake(['https://fflogs.test/graphql' => Http::response(['error' => 'PRIVATE'], 429, ['Retry-After' => '120', 'X-Request-ID' => 'request-42'])]);
    app(FFLogsClient::class)->query(['query' => '{ rateLimitData { limitPerHour } }']);

    Queue::assertPushed(SendDiscordAdminReportJob::class, function ($job) {
        expect($job->message)->toContain('HTTP status: 429', 'Retry after (seconds): 120', 'request-42', 'GraphQL API request')->not->toContain('PRIVATE');

        return true;
    });
});

it('distinguishes GraphQL errors from an HTTP transport failure', function () {
    Cache::put('fflogs:client_credentials_token', 'token');
    Http::fake(['https://fflogs.test/graphql' => Http::response(['errors' => [['message' => 'PRIVATE'], ['message' => 'PRIVATE']]])]);
    $this->artisan('fflogs:check-health')->assertFailed();
    Queue::assertPushed(SendDiscordAdminReportJob::class, function ($job) {
        expect($job->message)->toContain('GraphQL returned errors', 'GraphQL error count: 2', 'HTTP status: 200')->not->toContain('PRIVATE');

        return true;
    });
});
