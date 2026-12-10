<?php

use App\Http\Controllers\Api\GroupApiController;
use App\Http\Middleware\AuthenticateGroupIntegration;
use Illuminate\Support\Facades\Route;

Route::domain(config('integration_api.docs_host'))->prefix('group/v1')->middleware('throttle:120,1')
    ->controller(GroupApiController::class)->name('api.group.')->group(function () {
        Route::get('group', 'group')->middleware(AuthenticateGroupIntegration::class.':group:read')->name('show');

        Route::middleware(AuthenticateGroupIntegration::class.':resources:read')->group(function () {
            Route::get('resources', 'resources')->name('resources');
            Route::get('resources/{resource}', 'resource')->whereNumber('resource')->name('resources.show');
            Route::get('resources/{resource}/assets/{image}', 'resourceAsset')->whereNumber('resource')->whereUuid('image')->name('resources.assets.show');
            Route::get('resource-commands', 'resourceCommands')->name('resource-commands');
            Route::get('resource-commands/{command}', 'resourceCommand')->where('command', '[A-Za-z0-9-]{1,64}')->name('resource-commands.show');
        });

        Route::middleware(AuthenticateGroupIntegration::class.':runs:read')->group(function () {
            Route::get('runs', 'runs')->name('runs');
            Route::get('runs/{run}', 'runs')->whereNumber('run')->name('runs.show');
        });

        Route::middleware(AuthenticateGroupIntegration::class.':members:read')->group(function () {
            Route::get('members', 'members')->name('members');
            Route::get('members/{member}', 'members')->whereNumber('member')->name('members.show');
        });

        Route::middleware(AuthenticateGroupIntegration::class.':applications:read')->group(function () {
            Route::get('runs/{run}/applications', 'applications')->whereNumber('run')->name('applications');
            Route::get('runs/{run}/applications/{application}', 'applications')->whereNumber(['run', 'application'])->name('applications.show');
        });
    });
