<?php

use App\Jobs\CheckIntegrationClientHealthJob;
use App\Models\PendingSocialLink;
use App\Services\Characters\ParticipationVerification;
use App\Services\GroupApi\GroupApiSandbox;
use App\Services\Runs\RunSearchActivityRanking;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Minishlink\WebPush\VAPID;

Artisan::command('webpush:keys', function () {
    if (filled(config('services.web_push.public_key')) || filled(config('services.web_push.private_key'))) {
        $this->error('Web Push keys are already configured.');

        return 1;
    }

    $keys = VAPID::createVapidKeys();
    Env::writeVariables([
        'WEB_PUSH_PUBLIC_KEY' => $keys['publicKey'],
        'WEB_PUSH_PRIVATE_KEY' => $keys['privateKey'],
    ], app()->environmentFilePath());
    $this->info('Web Push keys saved to the environment file.');
})->purpose('Generate the deployment’s Web Push identity');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('runs:refresh-activity-popularity', function (RunSearchActivityRanking $ranking) {
    $ranking->refreshPopularity();
    $this->info('Updated run search activity popularity.');
})->purpose('Refresh activity popularity for the run search picker');

Schedule::command('runs:refresh-activity-popularity')->dailyAt('03:00')->withoutOverlapping()->onOneServer();
Schedule::command('runs:extend-recurring-schedules')->dailyAt('00:05')->timezone('UTC')->withoutOverlapping()->onOneServer();
Artisan::command('characters:finalize-participation', function (ParticipationVerification $verification) {
    $verification->finalizeDue();
})->purpose('Finalize character verification after the attendance correction window');
Schedule::command('characters:finalize-participation')->everyMinute()->withoutOverlapping();
Schedule::command('notifications:dispatch-run-reminders')->everyMinute()->withoutOverlapping();
Schedule::command('discord:dispatch-pending-welcomes')->everyMinute()->withoutOverlapping();
Schedule::command('resources:cleanup-images')->hourly()->withoutOverlapping();
Schedule::command('images:prune-variants')->hourly()->withoutOverlapping();
Schedule::call(fn () => app(GroupApiSandbox::class)->pruneOrphanedRuns())
    ->name('group-api:prune-orphaned-sandbox-runs')->daily()->withoutOverlapping();
Schedule::job(new CheckIntegrationClientHealthJob)->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('fflogs:check-health')->everyFiveMinutes()->withoutOverlapping()->onOneServer()
    ->when(fn () => (bool) config('services.ff_logs.healthcheck_enabled'));
Schedule::command('model:prune', ['--model' => [PendingSocialLink::class]])->hourly()->withoutOverlapping();
