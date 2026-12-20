<?php

use App\Http\Controllers\AccountApplicationController;
use App\Http\Controllers\AccountFlagController;
use App\Http\Controllers\AccountNotificationController;
use App\Http\Controllers\WebPushSubscriptionController;
use App\Http\Controllers\ActivityGroupFollowUpController;
use App\Http\Controllers\ActivityTypeController;
use App\Http\Controllers\AdminApprovedApplicationSiteController;
use App\Http\Controllers\AdminCharacterController;
use App\Http\Controllers\AdminCharacterTransferController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminDiscordGuildIntegrationController;
use App\Http\Controllers\AdminFflogsPlaygroundController;
use App\Http\Controllers\AdminQuotaController;
use App\Http\Controllers\AdminSiteEventController;
use App\Http\Controllers\SiteEventController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BannedAccountController;
use App\Http\Controllers\BozjaItemController;
use App\Http\Controllers\Calculator\CalculatorCatalogController;
use App\Http\Controllers\Calculator\CalculatorController;
use App\Http\Controllers\CharacterClassController;
use App\Http\Controllers\CharacterController;
use App\Http\Controllers\DashboardProfileCustomizationController;
use App\Http\Controllers\DiscordAppInstallController;
use App\Http\Controllers\DiscordAuthController;
use App\Http\Controllers\FeaturedGroupController;
use App\Http\Controllers\GameIconController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\GroupActivityAllianceProgressController;
use App\Http\Controllers\GroupActivityHolsterLoadoutController;
use App\Http\Controllers\GroupActivityApplicantQueueController;
use App\Http\Controllers\GroupActivityApplicationController;
use App\Http\Controllers\GroupActivityApplicationDeclineController;
use App\Http\Controllers\GroupActivityApplicationRecordController;
use App\Http\Controllers\GroupActivityCalendarController;
use App\Http\Controllers\GroupActivityCompletionController;
use App\Http\Controllers\GroupActivityController;
use App\Http\Controllers\ExternalRunController;
use App\Http\Controllers\GroupActivityDiscordParticipantController;
use App\Http\Controllers\GroupActivityDuplicationController;
use App\Http\Controllers\GroupActivitySeriesController;
use App\Http\Controllers\GroupActivityFflogsCompletionPreviewController;
use App\Http\Controllers\GroupActivityFflogsController;
use App\Http\Controllers\GroupActivityFillInSlotController;
use App\Http\Controllers\GroupActivityManagementDataController;
use App\Http\Controllers\GroupActivityManagementWarningController;
use App\Http\Controllers\GroupActivityManualSlotAssignmentOptionsController;
use App\Http\Controllers\GroupActivityPartyFinderInfoController;
use App\Http\Controllers\GroupActivityRosterDiscordController;
use App\Http\Controllers\GroupActivityRosterExportController;
use App\Http\Controllers\GroupActivitySelfAssignmentController;
use App\Http\Controllers\GuestActivitySelfAssignmentController;
use App\Http\Controllers\GroupActivitySlotApplicationReviewWarningController;
use App\Http\Controllers\GroupActivitySlotAssignmentContextController;
use App\Http\Controllers\GroupActivitySlotAssignmentController;
use App\Http\Controllers\GroupActivitySlotCheckInController;
use App\Http\Controllers\GroupActivitySlotCompositionHintController;
use App\Http\Controllers\GroupActivitySlotDesignationController;
use App\Http\Controllers\GroupActivitySlotGroupCompositionPresetController;
use App\Http\Controllers\GroupActivitySlotMissingController;
use App\Http\Controllers\GroupActivitySlotReselectionController;
use App\Http\Controllers\GroupActivitySlotSwapController;
use App\Http\Controllers\GroupActivitySlotUnassignmentController;
use App\Http\Controllers\GroupAuditLogController;
use App\Http\Controllers\GroupAvailabilityController;
use App\Http\Controllers\GroupBozjaHolsterController;
use App\Http\Controllers\GroupContentController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\GroupDashboardController;
use App\Http\Controllers\GroupDiscordIntegrationController;
use App\Http\Controllers\GroupIntegrationConsentController;
use App\Http\Controllers\GroupIntegrationSettingsController;
use App\Http\Controllers\GroupInviteController;
use App\Http\Controllers\GroupLeaderboardController;
use App\Http\Controllers\GroupLegacyLeaderboardController;
use App\Http\Controllers\GroupMemberController;
use App\Http\Controllers\GroupMemberNoteController;
use App\Http\Controllers\GroupMembershipApplicationController;
use App\Http\Controllers\GroupMembershipApplicationFormController;
use App\Http\Controllers\GroupMembershipApplicationReviewController;
use App\Http\Controllers\GroupMembershipController;
use App\Http\Controllers\GroupMembershipRequestController;
use App\Http\Controllers\GroupPastParticipantController;
use App\Http\Controllers\GroupPersonalInvitationController;
use App\Http\Controllers\GroupPhantomCompositionController;
use App\Http\Controllers\GroupResourceController;
use App\Http\Controllers\GroupRunListController;
use App\Http\Controllers\GroupSettingsController;
use App\Http\Controllers\GroupShortcutController;
use App\Http\Controllers\GroupStatisticsController;
use App\Http\Controllers\ImageTransformController;
use App\Http\Controllers\IntegrationClientController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MyCalendarController;
use App\Http\Controllers\PhantomJobController;
use App\Http\Controllers\Planner\PlannerController;
use App\Http\Controllers\Planner\RaidPlanController;
use App\Http\Controllers\Planner\RaidPlanImageController;
use App\Http\Controllers\Planner\RaidPlanPageController;
use App\Http\Controllers\RaidPositionController;
use App\Http\Controllers\RunDiscoveryController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SettingsLinkedSessionController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SocialAccountController;
use App\Http\Controllers\SocialAccountLinkController;
use App\Http\Controllers\SystemNotificationController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserOnboardingController;
use App\Http\Controllers\UserProfileController;
use App\Http\Controllers\V2CharacterClaimController;
use App\Http\Controllers\V2CharacterCreateController;
use App\Http\Controllers\V2HomeController;
use App\Http\Controllers\XIVAuthController;
use App\Http\Controllers\XivPluginDeviceAuthorizationController;
use App\Http\Controllers\XivPluginDeviceController;
use App\Http\Middleware\ApplyLocale;
use App\Http\Middleware\VerifyEmailIfAuthenticated;
use App\Services\Auth\GuestAccountSession;
use App\Models\GroupInvite;
use App\Services\Auth\PendingSocialLinkStore;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Public Marketing, Legal, And Discovery Pages
|--------------------------------------------------------------------------
*/

Route::pattern('locale', implode('|', ApplyLocale::SUPPORTED_LOCALES));

$appHost = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'fullparty.test';

// Extensionless URL: static-file Nginx locations must not intercept transformation requests.
Route::domain($appHost)->get('/images/transform', ImageTransformController::class)
    ->withoutMiddleware('web')->middleware('throttle:300,1')->name('images.transform');

require __DIR__.'/resources.php';
require __DIR__.'/api_docs.php';

Route::domain('plan.'.$appHost)
    ->name('planner.')
    ->group(function () {
        Route::get('/', PlannerController::class)->name('index');
        Route::post('/raid-plans', [RaidPlanController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('raid-plans.store');
        Route::get('/view/{token}', [RaidPlanPageController::class, 'view'])
            ->where('token', '[A-Za-z0-9]{48}')
            ->name('view');
        Route::get('/edit/{token}', [RaidPlanPageController::class, 'edit'])
            ->where('token', '[A-Za-z0-9]{48}')
            ->name('edit');
        Route::patch('/edit/{token}', [RaidPlanController::class, 'update'])
            ->middleware('throttle:60,1')
            ->where('token', '[A-Za-z0-9]{48}')
            ->name('raid-plans.update');
        Route::post('/edit/{token}/assets/images', RaidPlanImageController::class)
            ->middleware('throttle:20,1')
            ->where('token', '[A-Za-z0-9]{48}')
            ->name('raid-plans.images.store');
    });

Route::domain('math.'.$appHost)
    ->name('calculator.')
    ->middleware(['auth', 'verified', 'admin'])
    ->group(function () {
        Route::get('/', CalculatorController::class)->name('index');
        Route::get('/catalog', [CalculatorCatalogController::class, 'index'])->name('catalog');
        Route::get('/actions/{calculatorAction}', [CalculatorCatalogController::class, 'action'])->name('actions.show');
        Route::get('/traits/{calculatorTrait}', [CalculatorCatalogController::class, 'trait'])->name('traits.show');
    });

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

$redirectToLocalizedPath = function (Request $request, string $path = '') {
    $locale = $request->session()->get('locale')
        ?? $request->cookie('locale')
        ?? config('app.locale');

    if (! in_array($locale, ApplyLocale::SUPPORTED_LOCALES, true)) {
        $locale = config('app.locale');
    }

    $targetPath = trim($path, '/');
    $target = '/'.$locale.($targetPath !== '' ? '/'.$targetPath : '');
    $queryString = $request->getQueryString();

    if ($queryString) {
        $target .= '?'.$queryString;
    }

    return redirect()->to($target);
};

Route::post('/locale', [LocaleController::class, 'update'])->name('locale.legacy-update');

Route::get('/privacy-policy', fn (Request $request) => $redirectToLocalizedPath($request, 'privacy-policy'));
Route::get('/cookies', fn (Request $request) => $redirectToLocalizedPath($request, 'cookies'));
Route::get('/group-search-results', fn (Request $request) => $redirectToLocalizedPath($request, 'group-search-results'));
Route::get('/dashboard', fn (Request $request) => $redirectToLocalizedPath($request, 'home'));
Route::get('/xivplugin', [XivPluginDeviceController::class, 'show'])->name('xivplugin.device');
Route::get('/xivplugin/authorize', XivPluginDeviceAuthorizationController::class)
    ->middleware('auth')
    ->name('xivplugin.device.authorize');

Route::get('/auth/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
    $request->fulfill();

    return redirect()->route('dashboard');
})->middleware(['auth', 'signed']);

Route::middleware(['auth', 'verified'])->prefix('auth/discord-app')->group(function () {
    Route::get('/user/redirect', [DiscordAppInstallController::class, 'redirectUserInstall'])
        ->middleware('throttle:oauth')
        ->name('discord-app.user.redirect');
    Route::get('/user/callback', [DiscordAppInstallController::class, 'callbackUserInstall'])
        ->middleware('throttle:oauth')
        ->name('discord-app.user.callback');
    Route::get('/guild/redirect', [DiscordAppInstallController::class, 'redirectGuildInstall'])
        ->middleware('throttle:oauth')
        ->name('discord-app.guild.redirect');
    Route::get('/guild/callback', [DiscordAppInstallController::class, 'callbackGuildInstall'])
        ->middleware('throttle:oauth')
        ->name('discord-app.guild.callback');
});

Route::get('/forms/{surveyForm:slug}', [\App\Http\Controllers\SurveyFormController::class, 'show'])->middleware('cache.headers:private;no_store')->where('surveyForm', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('forms.show');
Route::post('/forms/{surveyForm:slug}', [\App\Http\Controllers\SurveyFormController::class, 'store'])->middleware('throttle:forms.submit')->where('surveyForm', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('forms.submit');

foreach (['auth', 'dashboard', 'runs', 'events', 'groups', 'invite', 'settings', 'account', 'characters', 'profile', 'admin'] as $prefix) {
    Route::get("/{$prefix}/{path?}", fn (Request $request, ?string $path = null) => $redirectToLocalizedPath($request, trim($prefix.'/'.($path ?? ''), '/')))
        ->where('path', '.*');
}

Route::prefix('{locale?}')
    ->where(['locale' => implode('|', ApplyLocale::SUPPORTED_LOCALES)])
    ->group(function () {
        Route::get('/', fn (Request $request, GuestAccountSession $guests) => redirect()->route(
            $request->user() || $guests->current($request) ? 'dashboard' : 'dashboard.runs.index'
        ))->name('home');
        Route::get('/home', V2HomeController::class)->middleware(VerifyEmailIfAuthenticated::class)->name('dashboard');
        Route::get('/events/{siteEvent:slug}', [SiteEventController::class, 'show'])->name('events.show');
        Route::get('/events/{siteEvent:slug}/images/{key}', [SiteEventController::class, 'image'])->name('events.image');
        Route::get('/profile/{user}', [UserProfileController::class, 'show'])->whereNumber('user')
            ->middleware('cache.headers:private;no_store')->name('profile.show');
        Route::get('/profile/{user}/runs', [UserProfileController::class, 'history'])->whereNumber('user')
            ->middleware('cache.headers:private;no_store')->name('profile.runs');
        Route::get('/dashboard', fn () => redirect()->route('dashboard'));

        Route::get('/dashboard/runs', fn (Request $request) => redirect()->to(
            url()->query(route('dashboard.runs.index'), $request->query()), 301
        ));
        Route::prefix('runs')->name('dashboard.runs.')->controller(RunDiscoveryController::class)
            ->middleware(VerifyEmailIfAuthenticated::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/search-options', 'searchOptions')->name('search-options');
                Route::get('/discovery', 'discover')->name('discover');
                Route::get('/discovery/calendar', 'calendar')->name('calendar');
                Route::get('/discovery/count', 'count')->name('discover-count');
            });

        Route::get('/changelog', [\App\Http\Controllers\ChangelogController::class, 'index'])->name('changelog.index');
        Route::get('/changelog/latest', [\App\Http\Controllers\ChangelogController::class, 'latest'])->name('changelog.latest');
        Route::get('/changelog/{changelogEntry}', [\App\Http\Controllers\ChangelogController::class, 'show'])->whereNumber('changelogEntry')->name('changelog.show');
        Route::post('/changelog/{changelogEntry}/read', [\App\Http\Controllers\ChangelogController::class, 'read'])->middleware('auth')->whereNumber('changelogEntry')->name('changelog.read');

        Route::get('/privacy-policy', function () {
            return Inertia::render('Legal/PrivacyPolicy');
        })->name('legal.privacy');

        Route::get('/cookies', function () {
            return Inertia::render('Legal/CookiesPolicy', [
                'cookie_settings' => [
                    'session_name' => config('session.cookie'),
                    'session_minutes' => (int) config('session.lifetime'),
                    'session_expires_on_close' => (bool) config('session.expire_on_close'),
                ],
            ]);
        })->name('legal.cookies');

        /*
        |--------------------------------------------------------------------------
        | Visible Groups, Activities, And Invite Pages
        |--------------------------------------------------------------------------
        |
        | These routes must remain safe for guests and must not leak private activity
        | details without a valid secret key or guest access token.
        |
        */

        Route::get('/groups/{group:slug}/activities/{activity}/guest-self-assignments/characters/{lodestoneId}/jobs', [GuestActivitySelfAssignmentController::class, 'jobs'])
            ->where('lodestoneId', '[1-9][0-9]{0,19}')
            ->middleware(['throttle:guest.application', 'throttle:external.lookup'])
            ->name('groups.activities.guest-self-assignments.jobs');
        Route::post('/groups/{group:slug}/activities/{activity}/guest-self-assignments/slots/{slot}', [GuestActivitySelfAssignmentController::class, 'store'])
            ->middleware(['throttle:guest.application', 'throttle:application.submit', 'roster.write'])
            ->name('groups.activities.guest-self-assignments.store');
        Route::get('/groups/{group:slug}/activities/{activity}/guest-self-assignments/{accessToken}', [GuestActivitySelfAssignmentController::class, 'show'])
            ->where('accessToken', '[A-Za-z0-9]{40}')
            ->middleware('throttle:guest.application')
            ->name('groups.activities.guest-self-assignments.show');
        Route::delete('/groups/{group:slug}/activities/{activity}/guest-self-assignments/{accessToken}', [GuestActivitySelfAssignmentController::class, 'destroy'])
            ->where('accessToken', '[A-Za-z0-9]{40}')
            ->middleware(['throttle:guest.application', 'roster.write'])
            ->name('groups.activities.guest-self-assignments.destroy');

        // Activity application entry points and guest application flows.
        Route::get('/groups/{group:slug}/activities/{activity}/application/{secretKey?}', [GroupActivityApplicationController::class, 'show'])
            ->where('secretKey', '[A-Za-z0-9]{40}')
            ->middleware('throttle:guest.application')
            ->name('groups.activities.application');

        Route::post('/groups/{group:slug}/activities/{activity}/application/{secretKey?}', [GroupActivityApplicationController::class, 'store'])
            ->where('secretKey', '[A-Za-z0-9]{40}')
            ->middleware(['throttle:guest.application', 'throttle:application.submit', 'roster.write'])
            ->name('groups.activities.application.store');

        Route::get('/groups/{group:slug}/activities/{activity}/application-edit/{accessToken}/{secretKey?}', [GroupActivityApplicationController::class, 'editGuest'])
            ->where('accessToken', '[A-Za-z0-9]{40}')
            ->where('secretKey', '[A-Za-z0-9]{40}')
            ->middleware('throttle:guest.application')
            ->name('groups.activities.application.edit-guest');

        Route::put('/groups/{group:slug}/activities/{activity}/application-edit/{accessToken}/{secretKey?}', [GroupActivityApplicationController::class, 'updateGuest'])
            ->middleware('roster.write')
            ->where('accessToken', '[A-Za-z0-9]{40}')
            ->where('secretKey', '[A-Za-z0-9]{40}')
            ->middleware('throttle:guest.application')
            ->name('groups.activities.application.update-guest');

        Route::delete('/groups/{group:slug}/activities/{activity}/application-edit/{accessToken}/{secretKey?}', [GroupActivityApplicationController::class, 'destroyGuest'])
            ->middleware('roster.write')
            ->where('accessToken', '[A-Za-z0-9]{40}')
            ->where('secretKey', '[A-Za-z0-9]{40}')
            ->middleware('throttle:guest.application')
            ->name('groups.activities.application.destroy-guest');

        Route::get('/groups/{group:slug}/activities/{activity}/application-confirmation/{secretKey?}', [GroupActivityApplicationController::class, 'confirmation'])
            ->where('secretKey', '[A-Za-z0-9]{40}')
            ->middleware('throttle:guest.application')
            ->name('groups.activities.application.confirmation');

        Route::get('/groups/{group:slug}/activities/{activity}/application-status/{accessToken}/{secretKey?}', [GroupActivityApplicationController::class, 'status'])
            ->where('accessToken', '[A-Za-z0-9]{40}')
            ->where('secretKey', '[A-Za-z0-9]{40}')
            ->middleware('throttle:guest.application')
            ->name('groups.activities.application.status');

        Route::get('/groups/{group:slug}/activities/{activity}/application-search/{secretKey?}', [GroupActivityApplicationController::class, 'searchCharacters'])
            ->where('secretKey', '[A-Za-z0-9]{40}')
            ->middleware(['throttle:guest.application', 'throttle:external.lookup'])
            ->name('groups.activities.application.search-characters');

        Route::get('/groups/{group:slug}/activities/{activity}/calendar.ics/{secretKey?}', GroupActivityCalendarController::class)
            ->where('secretKey', '[A-Za-z0-9]{40}')
            ->name('groups.activities.calendar');

        Route::get('/groups/{group:slug}/activities/{activity}/alliance-progress', GroupActivityAllianceProgressController::class)
            ->middleware('throttle:external.lookup')
            ->name('groups.activities.alliance-progress');

        Route::get('/groups/{group:slug}/activities/{activity}/holster-loadouts/{field}', GroupActivityHolsterLoadoutController::class)
            ->whereNumber('field')->name('groups.activities.holster-loadout');

        Route::get('/groups/{group:slug}/activities/{activity}/external-roster/image', [ExternalRunController::class, 'image'])
            ->name('groups.activities.external-roster.image');
        Route::match(['put', 'delete'], '/groups/{group:slug}/activities/{activity}/follow', [ExternalRunController::class, 'follow'])
            ->middleware('auth')->name('groups.activities.follow');
        Route::get('/groups/{group:slug}/activities/{activity}/follow/sign-in', [ExternalRunController::class, 'signIn'])
            ->name('groups.activities.follow.sign-in');

        // Public activity overview, with optional secret key for private activities.
        Route::get('/groups/{group:slug}/activities/{activity}/{secretKey?}', [GroupActivityController::class, 'overview'])
            ->where('secretKey', '[A-Za-z0-9]{40}')
            ->name('groups.activities.overview');

        // Public, read-only group dashboard pages for visible open-join groups.
        Route::prefix('groups/{group:slug}/dashboard')->middleware('group.dashboard.access')->group(function () {
            Route::get('/', [GroupDashboardController::class, 'show'])->name('groups.dashboard');
            Route::get('/activities', [GroupActivityController::class, 'index'])->name('groups.dashboard.activities.index');
        });

        // Group invite landing pages.
        Route::get('/invite/{token}', [GroupInviteController::class, 'show'])
            ->middleware('throttle:invite')
            ->name('groups.invites.show');

        /*
        |--------------------------------------------------------------------------
        | Authentication And Identity
        |--------------------------------------------------------------------------
        */

        Route::prefix('auth')->group(function () {
            Route::get('/link-social/{token}', [SocialAccountLinkController::class, 'show'])
                ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:oauth')->name('social-link.show');
            Route::post('/link-social/{token}', [SocialAccountLinkController::class, 'login'])
                ->where('token', '[A-Za-z0-9]{64}')->middleware(['throttle:login', 'throttle:oauth'])->name('social-link.login');
            Route::post('/link-social/{token}/complete', [SocialAccountLinkController::class, 'complete'])
                ->where('token', '[A-Za-z0-9]{64}')->middleware(['auth', 'verified', 'throttle:oauth'])->name('social-link.complete');
            Route::delete('/link-social/{token}', [SocialAccountLinkController::class, 'cancel'])
                ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:oauth')->name('social-link.cancel');

            // Guest entry: login and registration.
            Route::middleware('guest')->group(function () {
                Route::get('/login', function (Request $request) {
                    $inviteToken = $request->query('invite');

                    if (is_string($inviteToken) && GroupInvite::query()->where('token', $inviteToken)->exists()) {
                        $request->session()->put(
                            'url.intended',
                            route('groups.invites.show', ['token' => $inviteToken]),
                        );
                    }

                    return Inertia::render('auth/Login');
                })->name('login');

                Route::get('/register', function () {
                    return Inertia::render('auth/Register');
                })->name('register');

                Route::get('/forgot-password', function () {
                    return Inertia::render('auth/ForgotPassword');
                })->name('password.request');

                Route::post('/forgot-password', [AuthController::class, 'sendPasswordResetLink'])
                    ->middleware('throttle:auth.email')
                    ->name('password.email');

                Route::get('/reset-password/{token}', function (Request $request, string $token) {
                    return Inertia::render('auth/ResetPassword', [
                        'token' => $token,
                        'email' => $request->query('email'),
                    ]);
                })->name('password.reset');

                Route::post('/reset-password', [AuthController::class, 'resetPassword'])
                    ->middleware('throttle:auth.email')
                    ->name('password.update');

                Route::post('/register', [AuthController::class, 'register'])
                    ->middleware('throttle:auth.registration')
                    ->name('register.store');
                Route::post('/login', [AuthController::class, 'login'])
                    ->middleware('throttle:login')
                    ->name('login.store');
            });

            // Email verification lifecycle.
            Route::get('/email/verify', function () {
                return Inertia::render('auth/VerifyEmail', [
                    'email' => request()->user()->email,
                    'status' => session('status'),
                    'pendingSocialLinkUrl' => app(PendingSocialLinkStore::class)->resumeUrl(request()),
                ]);
            })->middleware('auth')->name('verification.notice');

            Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
                $request->fulfill();

                return redirect()->to(app(PendingSocialLinkStore::class)->resumeUrl($request) ?? route('dashboard'));
            })->middleware(['auth', 'signed'])->name('verification.verify');

            Route::post('/email/verification-notification', function (Request $request) {
                $request->user()->sendEmailVerificationNotification();

                return back()->with('status', 'verification-link-sent');
            })->middleware(['auth', 'throttle:6,1'])->name('verification.send');

            // Social sign-in providers.
            Route::get('/google/redirect', [GoogleAuthController::class, 'redirect'])->middleware('throttle:oauth')->name('google.redirect');
            Route::get('/google/callback', [GoogleAuthController::class, 'callback'])->middleware('throttle:oauth')->name('google.callback');

            Route::get('/discord/redirect', [DiscordAuthController::class, 'redirect'])->middleware('throttle:oauth')->name('discord.redirect');
            Route::get('/discord/callback', [DiscordAuthController::class, 'callback'])->middleware('throttle:oauth')->name('discord.callback');

            Route::get('/xivauth/redirect', [XIVAuthController::class, 'redirect'])->middleware('throttle:oauth')->name('xivauth.redirect');
            Route::get('/xivauth/callback', [XIVAuthController::class, 'callback'])->middleware('throttle:oauth')->name('xivauth.callback');

            // Logout remains available even before email verification completes.
            Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        });

        /*
        |--------------------------------------------------------------------------
        | Locale Switching
        |--------------------------------------------------------------------------
        */

        Route::post('/locale', [LocaleController::class, 'update'])->name('locale.update');

        Route::get('/account/banned', BannedAccountController::class)
            ->middleware('auth')->name('account.banned');

        /*
        |--------------------------------------------------------------------------
        | Authenticated And Verified Application Surface
        |--------------------------------------------------------------------------
        */

        Route::middleware(['auth', 'verified'])->group(function () {
            Route::get('/editor/game-icons', GameIconController::class)->name('editor.game-icons');
            require __DIR__.'/reports.php';
            /*
            |--------------------------------------------------------------------------
            | Home
            |--------------------------------------------------------------------------
            */

            Route::post('/profile/{user}/setup/celebration', [UserProfileController::class, 'startCelebration'])->whereNumber('user')->name('profile.setup.celebration');
            Route::put('/profile/{user}', [DashboardProfileCustomizationController::class, 'update'])->whereNumber('user')->name('profile.update');
            Route::get('/profile/{user}/groups', [UserProfileController::class, 'groups'])->whereNumber('user')->name('profile.groups');
            Route::put('/profile/{user}/groups', [UserProfileController::class, 'updateGroups'])->whereNumber('user')->name('profile.groups.update');
            Route::put('/profile/{user}/showcase', [UserProfileController::class, 'updateShowcase'])->whereNumber('user')->name('profile.showcase.update');
            Route::put('/settings/platforms', [UserController::class, 'updatePlatforms'])->name('settings.platforms');
            Route::patch('/onboarding', [UserOnboardingController::class, 'update'])->name('onboarding.update');
            Route::post('/onboarding/complete', [UserOnboardingController::class, 'complete'])->name('onboarding.complete');
            Route::post('/onboarding/medas/complete', [UserOnboardingController::class, 'completeMedasSetup'])->name('onboarding.medas.complete');
            Route::get('/dashboard/search', GlobalSearchController::class)->name('dashboard.search');
            Route::prefix('runs')->name('dashboard.runs.')->controller(RunDiscoveryController::class)->group(function () {
                Route::post('/{activity}/save', 'save')->name('save');
                Route::delete('/{activity}/save', 'unsave')->name('unsave');
            });

            /*
            |--------------------------------------------------------------------------
            | Groups: Discovery And Creation
            |--------------------------------------------------------------------------
            */

            Route::get('/groups', [GroupController::class, 'index'])->name('groups.index');
            Route::get('/groups/create', [GroupController::class, 'create'])->name('groups.create');
            Route::get('/groups/requests', [GroupMembershipRequestController::class, 'index'])->name('groups.requests.index');
            Route::get('/groups/featured', [GroupController::class, 'featured'])->name('groups.featured');
            Route::get('/groups/{group:slug}/details', [GroupController::class, 'details'])->name('groups.details');
            Route::get('/group-search-results', [GroupController::class, 'search'])->name('groups.search');
            Route::post('/groups', [GroupController::class, 'store'])
                ->middleware('throttle:group.create')
                ->name('groups.store');
            Route::delete('/groups/{group:slug}', [GroupController::class, 'destroy'])->name('groups.destroy');

            // Signed-in user application updates.
            Route::put('/groups/{group:slug}/activities/{activity}/application/{secretKey?}', [GroupActivityApplicationController::class, 'update'])
                ->middleware('roster.write')
                ->where('secretKey', '[A-Za-z0-9]{40}')
                ->name('groups.activities.application.update');

            Route::post('/groups/{group:slug}/activities/{activity}/slots/{slot}/self-assign/{secretKey?}', [GroupActivitySelfAssignmentController::class, 'store'])
                ->middleware('roster.write')
                ->where('secretKey', '[A-Za-z0-9]{40}')
                ->name('groups.activities.self-assignments.store');

            Route::delete('/groups/{group:slug}/activities/{activity}/slots/{slot}/self-assign/{secretKey?}', [GroupActivitySelfAssignmentController::class, 'destroy'])
                ->middleware('roster.write')
                ->where('secretKey', '[A-Za-z0-9]{40}')
                ->name('groups.activities.self-assignments.destroy');

            /*
            |--------------------------------------------------------------------------
            | Groups: Membership And Moderation
            |--------------------------------------------------------------------------
            */

            Route::post('/groups/{group:slug}/join', [GroupMembershipController::class, 'join'])
                ->middleware('throttle:membership.write')
                ->name('groups.join');
            Route::get('/groups/{group:slug}/membership-application', [GroupMembershipApplicationController::class, 'create'])->name('groups.membership-applications.create');
            Route::post('/groups/{group:slug}/membership-application', [GroupMembershipApplicationController::class, 'store'])
                ->middleware('throttle:membership.write')
                ->name('groups.membership-applications.store');
            Route::put('/groups/{group:slug}/membership-application', [GroupMembershipApplicationController::class, 'update'])->name('groups.membership-applications.update');
            Route::post('/groups/{group:slug}/leave', [GroupMembershipController::class, 'leave'])->name('groups.leave');
            Route::patch('/groups/{group:slug}/notifications', [GroupMembershipController::class, 'updateNotifications'])->name('groups.notifications.update');
            Route::put('/groups/{group:slug}/members/{user}', [GroupMembershipController::class, 'update'])->name('groups.members.update');
            Route::delete('/groups/{group:slug}/members/{user}', [GroupMembershipController::class, 'destroy'])->name('groups.members.destroy');
            Route::post('/groups/{group:slug}/members/{user}/ban', [GroupMembershipController::class, 'ban'])->name('groups.members.ban');
            Route::delete('/groups/{group:slug}/bans/{user}', [GroupMembershipController::class, 'unban'])->name('groups.members.unban');
            Route::post('/groups/{group:slug}/transfer-ownership', [GroupMembershipController::class, 'transferOwnership'])->name('groups.transfer-ownership');

            // Shared member notes used across member management surfaces.
            Route::get('/groups/{group:slug}/members/{user}/notes', [GroupMemberNoteController::class, 'show'])->name('groups.members.notes.show');
            Route::post('/groups/{group:slug}/members/{user}/notes', [GroupMemberNoteController::class, 'store'])
                ->middleware('throttle:group.content.write')
                ->name('groups.members.notes.store');
            Route::put('/groups/{group:slug}/member-notes/{note}', [GroupMemberNoteController::class, 'update'])->name('groups.members.notes.update');
            Route::delete('/groups/{group:slug}/member-notes/{note}', [GroupMemberNoteController::class, 'destroy'])->name('groups.members.notes.destroy');
            Route::post('/groups/{group:slug}/member-notes/{note}/addenda', [GroupMemberNoteController::class, 'storeAddendum'])
                ->middleware('throttle:group.content.write')
                ->name('groups.members.notes.addenda.store');
            Route::put('/groups/{group:slug}/member-note-addenda/{addendum}', [GroupMemberNoteController::class, 'updateAddendum'])->name('groups.members.notes.addenda.update');
            Route::delete('/groups/{group:slug}/member-note-addenda/{addendum}', [GroupMemberNoteController::class, 'destroyAddendum'])->name('groups.members.notes.addenda.destroy');

            // Invite management and acceptance.
            Route::post('/groups/{group:slug}/personal-invites', [GroupPersonalInvitationController::class, 'store'])
                ->middleware('throttle:group.content.write')->name('groups.personal-invites.store');
            Route::post('/groups/{group:slug}/invites/{invite}/resend', [GroupPersonalInvitationController::class, 'resend'])
                ->whereNumber('invite')->middleware('throttle:group.content.write')->name('groups.invites.resend');
            Route::post('/invite/{token}/decline', [GroupPersonalInvitationController::class, 'decline'])
                ->where('token', '[a-z0-9]{10}')->middleware('throttle:invite')->name('groups.invites.decline');

            // Backend-only post-run prompts; UI integration belongs to the run/application redesign.
            Route::get('/account/run-follow-ups', [ActivityGroupFollowUpController::class, 'index'])->name('account.run-follow-ups.index');
            Route::post('/account/run-follow-ups/{followUp}/presented', [ActivityGroupFollowUpController::class, 'presented'])
                ->whereNumber('followUp')->middleware('throttle:membership.write')->name('account.run-follow-ups.presented');
            Route::post('/account/run-follow-ups/{followUp}/dismiss', [ActivityGroupFollowUpController::class, 'dismiss'])
                ->whereNumber('followUp')->middleware('throttle:membership.write')->name('account.run-follow-ups.dismiss');
            Route::get('/groups/{group:slug}/activities/{activity}/group-follow-up', [ActivityGroupFollowUpController::class, 'show'])
                ->whereNumber('activity')->name('groups.activities.follow-up.show');
            Route::post('/groups/{group:slug}/activities/{activity}/group-follow-up/invites', [ActivityGroupFollowUpController::class, 'store'])
                ->whereNumber('activity')->middleware('throttle:group.content.write')->name('groups.activities.follow-up.invites.store');

            Route::post('/groups/{group:slug}/invites', [GroupInviteController::class, 'store'])
                ->middleware('throttle:group.content.write')
                ->name('groups.invites.store');
            Route::delete('/groups/{group:slug}/invites/{invite}', [GroupInviteController::class, 'destroy'])->name('groups.invites.destroy');
            Route::post('/invite/{token}/accept', [GroupInviteController::class, 'accept'])
                ->middleware(['throttle:invite', 'throttle:membership.write'])
                ->name('groups.invites.accept');

            /*
            |--------------------------------------------------------------------------
            | Group Dashboard Surface
            |--------------------------------------------------------------------------
            |
            | These routes are behind group dashboard access and power the internal
            | group management experience.
            |
            */

            Route::prefix('groups/{group:slug}/dashboard')->middleware('group.dashboard.access')->group(function () {
                // Group dashboard landing and non-activity sections.
                Route::get('/members', [GroupMemberController::class, 'index'])->name('groups.dashboard.members');
                Route::get('/past-participants', [GroupPastParticipantController::class, 'index'])->name('groups.dashboard.past-participants');
                Route::get('/past-participants/{user}/activity-summary', [GroupPastParticipantController::class, 'activitySummary'])->name('groups.dashboard.past-participants.activity-summary');
                Route::get('/resources', [GroupResourceController::class, 'index'])->name('groups.dashboard.resources.index');
                Route::get('/content/resources', [GroupResourceController::class, 'manage'])->name('groups.dashboard.resources.manage');
                Route::get('/content/resources/create', [GroupResourceController::class, 'manage'])->name('groups.dashboard.resources.create');
                Route::get('/resources/collections/{collectionSlug}', [GroupResourceController::class, 'collection'])->name('groups.dashboard.resources.collections.show');
                Route::get('/resources/holsters/{holster}', [GroupResourceController::class, 'holster'])->whereNumber('holster')->name('groups.dashboard.resources.holsters.show');
                Route::get('/resources/{slug}', [GroupResourceController::class, 'show'])->name('groups.dashboard.resources.show');
                Route::get('/resources/{slug}/history', [GroupResourceController::class, 'history'])->name('groups.dashboard.resources.history');
                Route::get('/content/resources/{resource}/edit', [GroupResourceController::class, 'edit'])->name('groups.dashboard.resources.edit');
                require __DIR__.'/resource-management.php';
                Route::get('/content', [GroupContentController::class, 'index'])->name('groups.dashboard.content.index');
                Route::post('/content/delubrum-reginae-savage/holsters', [GroupBozjaHolsterController::class, 'store'])->middleware('throttle:group.content.write')->name('groups.dashboard.content.delubrum-reginae-savage.holsters.store');
                Route::post('/content/delubrum-reginae-savage/holsters/{bozjaHolster}/clone', [GroupBozjaHolsterController::class, 'duplicate'])->middleware('throttle:group.content.write')->name('groups.dashboard.content.delubrum-reginae-savage.holsters.clone');
                Route::put('/content/delubrum-reginae-savage/holsters/{bozjaHolster}', [GroupBozjaHolsterController::class, 'update'])->name('groups.dashboard.content.delubrum-reginae-savage.holsters.update');
                Route::patch('/content/delubrum-reginae-savage/holsters/{bozjaHolster}/status', [GroupBozjaHolsterController::class, 'updateStatus'])->name('groups.dashboard.content.delubrum-reginae-savage.holsters.status.update');
                Route::patch('/content/delubrum-reginae-savage/holsters/{bozjaHolster}/default', [GroupBozjaHolsterController::class, 'makeDefault'])->name('groups.dashboard.content.delubrum-reginae-savage.holsters.default.update');
                Route::delete('/content/delubrum-reginae-savage/holsters/{bozjaHolster}', [GroupBozjaHolsterController::class, 'destroy'])->name('groups.dashboard.content.delubrum-reginae-savage.holsters.destroy');
                Route::get('/content/forked-tower-blood/phantom-compositions', [GroupPhantomCompositionController::class, 'index'])->name('groups.dashboard.content.forked-tower-blood.phantom-compositions.index');
                Route::post('/content/forked-tower-blood/phantom-compositions', [GroupPhantomCompositionController::class, 'store'])->middleware('throttle:group.content.write')->name('groups.dashboard.content.forked-tower-blood.phantom-compositions.store');
                Route::put('/content/forked-tower-blood/phantom-compositions/reorder', [GroupPhantomCompositionController::class, 'reorder'])->name('groups.dashboard.content.forked-tower-blood.phantom-compositions.reorder');
                Route::get('/content/forked-tower-blood/phantom-compositions/{phantomComposition}', [GroupPhantomCompositionController::class, 'show'])->name('groups.dashboard.content.forked-tower-blood.phantom-compositions.show');
                Route::put('/content/forked-tower-blood/phantom-compositions/{phantomComposition}', [GroupPhantomCompositionController::class, 'update'])->name('groups.dashboard.content.forked-tower-blood.phantom-compositions.update');
                Route::delete('/content/forked-tower-blood/phantom-compositions/{phantomComposition}', [GroupPhantomCompositionController::class, 'destroy'])->name('groups.dashboard.content.forked-tower-blood.phantom-compositions.destroy');
                Route::get('/members/{user}/activity-summary', [GroupMemberController::class, 'activitySummary'])->name('groups.dashboard.members.activity-summary');
                Route::get('/availability', GroupAvailabilityController::class)->name('groups.dashboard.availability');
                Route::get('/availability/selection', [GroupAvailabilityController::class, 'selection'])->name('groups.dashboard.availability.selection');
                Route::put('/availability/settings', [GroupAvailabilityController::class, 'updateSettings'])->name('groups.dashboard.availability.settings.update');
                Route::put('/availability/schedule', [GroupAvailabilityController::class, 'updateSchedule'])->name('groups.dashboard.availability.schedule.update');
                Route::get('/statistics', GroupStatisticsController::class)->name('groups.dashboard.statistics');
                Route::post('/statistics/refresh', [GroupStatisticsController::class, 'refresh'])->name('groups.dashboard.statistics.refresh');
                Route::get('/leaderboard', GroupLeaderboardController::class)->name('groups.dashboard.leaderboard');
                Route::get('/leaderboard/ranking', [GroupLeaderboardController::class, 'ranking'])->name('groups.dashboard.leaderboard.ranking');
                Route::post('/leaderboard/refresh', [GroupLeaderboardController::class, 'refresh'])->name('groups.dashboard.leaderboard.refresh');
                Route::get('/legacy-leaderboard', GroupLegacyLeaderboardController::class)->name('groups.dashboard.legacy-leaderboard');
                Route::get('/membership-applications', [GroupMembershipApplicationReviewController::class, 'index'])->name('groups.dashboard.membership-applications.index');
                Route::post('/membership-applications/{application}/approve', [GroupMembershipApplicationReviewController::class, 'approve'])->name('groups.dashboard.membership-applications.approve');
                Route::post('/membership-applications/{application}/decline', [GroupMembershipApplicationReviewController::class, 'decline'])->name('groups.dashboard.membership-applications.decline');
                Route::get('/membership-application-form', [GroupMembershipApplicationFormController::class, 'edit'])->name('groups.dashboard.membership-application-form.edit');
                Route::put('/membership-application-form', [GroupMembershipApplicationFormController::class, 'update'])->name('groups.dashboard.membership-application-form.update');
                Route::get('/settings', [GroupSettingsController::class, 'show'])->name('groups.dashboard.settings');
                Route::put('/settings', [GroupSettingsController::class, 'update'])->name('groups.dashboard.settings.update');
                Route::get('/settings/audit-log', [GroupAuditLogController::class, 'index'])->name('groups.dashboard.audit-log.data');
                Route::get('/settings/audit-log/{auditLog}', [GroupAuditLogController::class, 'show'])->whereNumber('auditLog')->name('groups.dashboard.audit-log.show');
                Route::put('/settings/discovery', [GroupSettingsController::class, 'updateDiscovery'])->name('groups.dashboard.discovery-settings.update');
                Route::put('/settings/shortcuts', [GroupShortcutController::class, 'update'])->name('groups.dashboard.shortcuts.update');
                Route::get('/settings/discord', [GroupDiscordIntegrationController::class, 'show'])->name('groups.dashboard.discord-integration.data');
                Route::get('/settings/sharing', [GroupIntegrationConsentController::class, 'index'])->name('groups.dashboard.sharing');
                Route::put('/settings/sharing/{integration}', [GroupIntegrationConsentController::class, 'update'])
                    ->whereNumber('integration')->middleware('throttle:membership.write')->name('groups.dashboard.sharing.update');
                Route::prefix('settings/integrations')->name('groups.dashboard.integrations.')->group(function () {
                    Route::get('/', [GroupIntegrationSettingsController::class, 'index'])->name('index');
                    Route::middleware('throttle:group.content.write')->group(function () {
                        Route::post('/', [GroupIntegrationSettingsController::class, 'store'])->name('store');
                        Route::put('/{integration}', [GroupIntegrationSettingsController::class, 'update'])->whereNumber('integration')->name('update');
                        Route::delete('/{integration}', [GroupIntegrationSettingsController::class, 'destroy'])->whereNumber('integration')->name('destroy');
                        Route::match(['post', 'delete'], '/{integration}/keys/{environment}', [GroupIntegrationSettingsController::class, 'key'])
                            ->whereNumber('integration')->whereIn('environment', ['development', 'production'])->name('key');
                        Route::post('/{integration}/mock-runs', [GroupIntegrationSettingsController::class, 'addMock'])->whereNumber('integration')->name('mock.store');
                        Route::delete('/{integration}/mock-runs/{mock}', [GroupIntegrationSettingsController::class, 'removeMock'])
                            ->whereNumber(['integration', 'mock'])->name('mock.destroy');
                    });
                });
                Route::post('/settings/discord/link-token', [GroupDiscordIntegrationController::class, 'generateToken'])->name('groups.dashboard.discord-integration.link-token');
                Route::put('/settings/discord', [GroupDiscordIntegrationController::class, 'updateSettings'])->name('groups.dashboard.discord-integration.settings.update');
                Route::delete('/settings/discord', [GroupDiscordIntegrationController::class, 'destroy'])->name('groups.dashboard.discord-integration.destroy');

                /*
                |--------------------------------------------------------------------------
                | Group Dashboard Activities: Pages And Core CRUD
                |--------------------------------------------------------------------------
                |
                | Keep static paths like /create and /edit easy to spot above the more
                | dynamic /activities/{activity} management routes.
                |
                */

                Route::get('/activities/create', [GroupActivityController::class, 'create'])->name('groups.dashboard.activities.create');
                Route::get('/activities/create/encounters', [GroupActivityController::class, 'searchEncounters'])->name('groups.dashboard.activities.create.encounters');
                Route::post('/activities', [GroupActivityController::class, 'store'])
                    ->middleware('throttle:run.create')
                    ->name('groups.dashboard.activities.store');
                Route::get('/activities/{activity}', [GroupActivityController::class, 'show'])->name('groups.dashboard.activities.show');
                Route::get('/activities/{activity}/edit', [GroupActivityController::class, 'edit'])->name('groups.dashboard.activities.edit');
                Route::put('/activities/{activity}', [GroupActivityController::class, 'update'])->middleware('roster.write:lifecycle')->name('groups.dashboard.activities.update');
                Route::delete('/activities/{activity}', [GroupActivityController::class, 'destroy'])->middleware('roster.write:lifecycle')->name('groups.dashboard.activities.destroy');

                /*
                |--------------------------------------------------------------------------
                | Group Dashboard Activities: Management Data And Read Models
                |--------------------------------------------------------------------------
                */

                // Full dashboard payloads, exports, and read-only queue details.
                Route::get('/activities/{activity}/management-data', [GroupActivityManagementDataController::class, 'show'])->name('groups.dashboard.activities.management-data');
                Route::get('/activities/{activity}/non-members', [GroupActivityManagementDataController::class, 'nonMembers'])->name('groups.dashboard.activities.non-members');
                Route::get('/activities/{activity}/roster-discord-ids', [GroupActivityRosterDiscordController::class, 'show'])->name('groups.dashboard.activities.roster-discord-ids');
                Route::delete('/activities/{activity}/management-warnings/{managementWarning}', [GroupActivityManagementWarningController::class, 'destroy'])->name('groups.dashboard.activities.management-warnings.destroy');
                Route::get('/activities/{activity}/party-finder-info/characters', [GroupActivityPartyFinderInfoController::class, 'characters'])->name('groups.dashboard.activities.party-finder-info.characters');
                Route::post('/activities/{activity}/party-finder-info', [GroupActivityPartyFinderInfoController::class, 'store'])->name('groups.dashboard.activities.party-finder-info.store');
                Route::get('/activities/{activity}/export-roster', [GroupActivityRosterExportController::class, 'show'])->name('groups.dashboard.activities.export-roster');
                Route::get('/activities/{activity}/applicant-queue', [GroupActivityApplicantQueueController::class, 'show'])->name('groups.dashboard.activities.applicant-queue');
                Route::get('/activities/{activity}/applicant-queue/applications/{application}', [GroupActivityApplicantQueueController::class, 'showApplication'])->name('groups.dashboard.activities.applicant-queue.application');
                Route::get('/activities/{activity}/applicant-queue/applications/{application}/notes', [GroupActivityApplicantQueueController::class, 'showApplicationNotes'])->name('groups.dashboard.activities.applicant-queue.application-notes');
                Route::post('/activities/{activity}/applicant-queue/applications/{application}/character-refresh', [GroupActivityApplicantQueueController::class, 'refreshApplicationCharacter'])
                    ->middleware('throttle:external.lookup')
                    ->name('groups.dashboard.activities.applicant-queue.application-character-refresh');

                // FF Logs lookups and completion previews.
                Route::get('/activities/{activity}/applications/{application}/record', [GroupActivityApplicationRecordController::class, 'show'])
                    ->middleware('throttle:external.lookup')
                    ->name('groups.dashboard.activities.application-record');
                Route::get('/activities/{activity}/characters/{character}/fflogs-progress', [GroupActivityFflogsController::class, 'show'])
                    ->middleware('throttle:external.lookup')
                    ->name('groups.dashboard.activities.fflogs-progress');
                Route::get('/activities/{activity}/applications/{application}/fflogs-progress', [GroupActivityFflogsController::class, 'showForApplication'])
                    ->middleware('throttle:external.lookup')
                    ->name('groups.dashboard.activities.application-fflogs-progress');
                Route::post('/activities/{activity}/fflogs-completion-preview', [GroupActivityFflogsCompletionPreviewController::class, 'show'])
                    ->middleware('throttle:external.lookup')
                    ->name('groups.dashboard.activities.fflogs-completion-preview');

                /*
                |--------------------------------------------------------------------------
                | Group Dashboard Activities: Assignment Context And Manual Options
                |--------------------------------------------------------------------------
                */

                // Modal bootstrap payloads for assignment flows.
                Route::get('/activities/{activity}/slots/{slot}/assignment-context', [GroupActivitySlotAssignmentContextController::class, 'show'])->name('groups.dashboard.activities.slot-assignments.context');
                Route::get('/activities/{activity}/slots/{slot}/class-progress', [GroupActivitySlotAssignmentContextController::class, 'classProgress'])->name('groups.dashboard.activities.slot-assignments.class-progress');
                Route::get('/activities/{activity}/slots/{slot}/manual-assignment-options', [GroupActivityManualSlotAssignmentOptionsController::class, 'show'])->name('groups.dashboard.activities.slot-manual-assignment-options.show');

                /*
                |--------------------------------------------------------------------------
                | Group Dashboard Activities: Roster, Attendance, And Queue Mutations
                |--------------------------------------------------------------------------
                */

                // Roster assignment and queue state changes.
                Route::post('/activities/{activity}/slots/{slot}/discord-participant', [GroupActivityDiscordParticipantController::class, 'store'])
                    ->middleware('throttle:10,1')
                    ->name('groups.dashboard.activities.discord-participants.store');
                Route::middleware('roster.write')->group(function (): void {
                    Route::post('/activities/{activity}/slot-swaps', [GroupActivitySlotSwapController::class, 'store'])->name('groups.dashboard.activities.slot-swaps.store');
                    Route::patch('/activities/{activity}/slots/{slot}/reselection', GroupActivitySlotReselectionController::class)->name('groups.dashboard.activities.slot-assignments.reselect');
                    Route::post('/activities/{activity}/fill-ins', [GroupActivityFillInSlotController::class, 'store'])->name('groups.dashboard.activities.fill-ins.store');
                    Route::patch('/activities/{activity}/fill-ins/{slot}', [GroupActivityFillInSlotController::class, 'update'])->name('groups.dashboard.activities.fill-ins.update');
                    Route::post('/activities/{activity}/slots/{slot}/assign-application', [GroupActivitySlotAssignmentController::class, 'store'])->name('groups.dashboard.activities.slot-assignments.store');
                    Route::post('/activities/{activity}/slots/{slot}/application-review-warning/clear', [GroupActivitySlotApplicationReviewWarningController::class, 'store'])->name('groups.dashboard.activities.slot-application-review-warnings.clear');
                    Route::post('/activities/{activity}/slots/{slot}/return-to-queue', [GroupActivitySlotUnassignmentController::class, 'store'])->name('groups.dashboard.activities.slot-unassignments.store');
                    Route::post('/activities/{activity}/applications/{application}/decline', [GroupActivityApplicationDeclineController::class, 'store'])->name('groups.dashboard.activities.application-declines.store');

                    // Designation and attendance.
                    Route::post('/activities/{activity}/raid-leaders/mark-group-staff', [GroupActivitySlotDesignationController::class, 'markGroupStaffRaidLeaders'])->name('groups.dashboard.activities.raid-leaders.mark-group-staff');
                    Route::post('/activities/{activity}/slots/{slot}/designation', [GroupActivitySlotDesignationController::class, 'store'])->name('groups.dashboard.activities.slot-designations.store');
                    Route::post('/activities/{activity}/slots/{slot}/composition-hints', [GroupActivitySlotCompositionHintController::class, 'update'])->name('groups.dashboard.activities.slot-composition-hints.update');
                    Route::post('/activities/{activity}/slot-groups/composition-preset', [GroupActivitySlotGroupCompositionPresetController::class, 'store'])->name('groups.dashboard.activities.slot-group-composition-presets.store');
                    Route::post('/activities/{activity}/slot-groups/composition-preset/apply-to-all', [GroupActivitySlotGroupCompositionPresetController::class, 'applyToAll'])->name('groups.dashboard.activities.slot-group-composition-presets.apply-to-all');
                    Route::post('/activities/{activity}/slots/{slot}/check-in', [GroupActivitySlotCheckInController::class, 'store'])->name('groups.dashboard.activities.slot-checkins.store');
                    Route::post('/activities/{activity}/slots/{slot}/mark-late', [GroupActivitySlotCheckInController::class, 'storeLate'])->name('groups.dashboard.activities.slot-checkins.late');
                    Route::post('/activities/{activity}/slots/{slot}/undo-check-in', [GroupActivitySlotCheckInController::class, 'undo'])->name('groups.dashboard.activities.slot-checkins.undo');
                    Route::post('/activities/{activity}/slot-groups/check-in', [GroupActivitySlotCheckInController::class, 'storeGroup'])->name('groups.dashboard.activities.slot-group-checkins.store');

                    // Missing assignment tracking.
                    Route::post('/activities/{activity}/slots/{slot}/mark-missing', [GroupActivitySlotMissingController::class, 'store'])->name('groups.dashboard.activities.slot-missing.store');
                    Route::post('/activities/{activity}/missing-assignments/{assignment}/undo', [GroupActivitySlotMissingController::class, 'undo'])->name('groups.dashboard.activities.slot-missing.undo');
                });

                /*
                |--------------------------------------------------------------------------
                | Group Dashboard Activities: Lifecycle Actions
                |--------------------------------------------------------------------------
                */

                Route::post('/activities/{activity}/external-roster', [ExternalRunController::class, 'roster'])->name('groups.dashboard.activities.external-roster');
                Route::post('/activities/{activity}/schedule', [GroupActivityController::class, 'schedule'])->name('groups.dashboard.activities.schedule');
                Route::get('/activities/{activity}/series', [GroupActivitySeriesController::class, 'show'])->name('groups.dashboard.activities.series.show');
                Route::patch('/activities/{activity}/series', [GroupActivitySeriesController::class, 'update'])
                    ->middleware('throttle:run.create')->name('groups.dashboard.activities.series.update');
                Route::post('/activities/{activity}/duplicate', [GroupActivityDuplicationController::class, 'store'])
                    ->middleware('throttle:run.create')
                    ->name('groups.dashboard.activities.duplicate');
                Route::post('/activities/{activity}/publish-roster', [GroupActivityController::class, 'publishRoster'])->middleware('roster.write')->name('groups.dashboard.activities.publish-roster');
                Route::post('/activities/{activity}/complete', [GroupActivityCompletionController::class, 'store'])->middleware('roster.write:lifecycle')->name('groups.dashboard.activities.complete');
                Route::post('/activities/{activity}/complete/attendance', [GroupActivityCompletionController::class, 'confirmAttendance'])->middleware('roster.write')->name('groups.dashboard.activities.complete.attendance');
                Route::post('/activities/{activity}/cancel', [GroupActivityController::class, 'cancel'])->middleware('roster.write:lifecycle')->name('groups.dashboard.activities.cancel');
            });

            /*
            |--------------------------------------------------------------------------
            | Account Settings
            |--------------------------------------------------------------------------
            */

            Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
            Route::post('/settings/username', [UserController::class, 'changeUsername'])->name('settings.username');
            Route::post('/settings/profile-picture', [UserController::class, 'changeProfilePicture'])->name('settings.profile-picture');
            Route::post('/settings/password', [UserController::class, 'changePassword'])->name('settings.password');
            Route::post('/settings/notifications', [UserController::class, 'changeNotificationSettings'])->name('settings.notifications');
            Route::post('/settings/notifications/review', [SettingsController::class, 'reviewNotifications'])->name('settings.notifications.review');
            Route::prefix('settings/notifications/push')->name('settings.push.')->middleware('throttle:30,1')->group(function () {
                Route::get('/', [WebPushSubscriptionController::class, 'show'])->name('show');
                Route::post('/', [WebPushSubscriptionController::class, 'store'])->name('store');
                Route::post('/preview', [WebPushSubscriptionController::class, 'preview'])->middleware('throttle:3,1,push-preview')->name('preview');
                Route::delete('/', [WebPushSubscriptionController::class, 'destroy'])->name('destroy');
            });
            Route::patch('/settings/time-display', [UserController::class, 'changeTimeDisplayPreference'])->name('settings.time-display');
            Route::patch('/settings/page-transition', [UserController::class, 'changePageTransitionPreference'])->name('settings.page-transition');
            Route::patch('/settings/seasonal-theme', [UserController::class, 'changeSeasonalThemePreference'])->name('settings.seasonal-theme');
            Route::post('/settings/discord-integration/link-token', [UserController::class, 'generateDiscordLinkToken'])->name('settings.discord-integration.link-token');
            Route::delete('/settings/discord-integration', [UserController::class, 'disconnectDiscordIntegration'])->name('settings.discord-integration.destroy');
            Route::delete('/settings/linked-sessions/{token}', [SettingsLinkedSessionController::class, 'destroy'])->name('settings.linked-sessions.destroy');
            Route::post('/settings/privacy', [UserController::class, 'changePrivacySettings'])->name('settings.privacy');
            Route::delete('/settings/account', [UserController::class, 'destroyAccount'])->name('settings.account.destroy');
            Route::delete('/settings/social-accounts/{socialAccount}', [SocialAccountController::class, 'destroy'])->name('settings.social-accounts.destroy');

            /*
            |--------------------------------------------------------------------------
            | Account Pages
            |--------------------------------------------------------------------------
            */

            Route::get('/account/characters', [CharacterController::class, 'list'])->name('account.characters');
            Route::get('/account/flags', AccountFlagController::class)->middleware('throttle:60,1')->name('account.flags.index');
            Route::get('/account/runs', MyCalendarController::class)->name('account.runs.index');
            Route::get('/account/applications', [AccountApplicationController::class, 'index'])->name('account.applications');
            Route::get('/account/applications/feed', [AccountApplicationController::class, 'feed'])->name('account.applications.feed');
            Route::delete('/account/applications/{application}', [AccountApplicationController::class, 'destroy'])->name('account.applications.destroy');
            Route::post('/groups/{group:slug}/run-list', [GroupRunListController::class, 'store'])->name('groups.run-list.store');
            Route::delete('/groups/{group:slug}/run-list', [GroupRunListController::class, 'destroy'])->name('groups.run-list.destroy');

            /*
            |--------------------------------------------------------------------------
            | Notification Inbox And Broadcast Opening
            |--------------------------------------------------------------------------
            */

            Route::get('/account/notifications', [AccountNotificationController::class, 'index'])->name('account.notifications.index');
            Route::get('/account/notifications/feed', [AccountNotificationController::class, 'feed'])->name('account.notifications.feed');
            Route::get('/account/notifications/summary', [AccountNotificationController::class, 'summary'])->name('account.notifications.summary');
            Route::post('/account/notifications/read-all', [AccountNotificationController::class, 'readAll'])->name('account.notifications.read-all');
            Route::post('/account/notifications/{notification}/read', [AccountNotificationController::class, 'read'])->name('account.notifications.read');
            Route::post('/account/notification-broadcasts/{broadcast}/read', [AccountNotificationController::class, 'readBroadcast'])->name('account.notifications.broadcasts.read');
            Route::get('/account/notifications/{notification}/open', [AccountNotificationController::class, 'open'])->name('account.notifications.open');
            Route::get('/account/notification-broadcasts/{broadcast}/open', [AccountNotificationController::class, 'openBroadcast'])->name('account.notifications.broadcasts.open');

            /*
            |--------------------------------------------------------------------------
            | Character Management
            |--------------------------------------------------------------------------
            */

            Route::get('/characters/add', V2CharacterCreateController::class)->name('characters.create');
            Route::post('/characters/transfers/{transfer}/complete', [\App\Http\Controllers\CharacterTransferCompletionController::class, 'store'])
                ->whereNumber('transfer')->middleware('throttle:external.lookup')->name('characters.transfer.complete');
            Route::prefix('characters/add')->middleware('throttle:external.lookup')->name('characters.onboarding.')->group(function () {
                Route::get('/search', [V2CharacterCreateController::class, 'search'])->name('search');
                Route::get('/xivauth', [V2CharacterCreateController::class, 'xivAuthCharacters'])->name('xivauth');
                Route::post('/', [V2CharacterCreateController::class, 'store'])->name('store');
                Route::post('/{character}/refresh', [V2CharacterCreateController::class, 'refresh'])->whereNumber('character')->name('refresh');
            });
            Route::get('/characters/claim/{character}', [V2CharacterClaimController::class, 'show'])->whereNumber('character')->name('characters.claim');
            Route::prefix('characters/claim/{character}')->whereNumber('character')->middleware('throttle:external.lookup')->name('characters.claim.')->group(function () {
                Route::post('/code', [V2CharacterClaimController::class, 'code'])->name('code');
                Route::post('/verify', [V2CharacterClaimController::class, 'verify'])->name('verify');
            });
            Route::post('/characters/exists', [CharacterController::class, 'exists'])
                ->middleware('throttle:external.lookup')
                ->name('characters.exists');
            Route::post('/characters/verify', [CharacterController::class, 'verify'])
                ->middleware('throttle:external.lookup')
                ->name('characters.verify');
            Route::post('/characters/{character}/refresh', [CharacterController::class, 'refreshCharacterData'])
                ->middleware('throttle:external.lookup')
                ->name('characters.refresh');
            Route::post('/characters/{character}/make-primary', [CharacterController::class, 'makePrimary'])->name('characters.make-primary');
            Route::delete('/characters/{character}', [CharacterController::class, 'destroy'])->name('characters.destroy');
            Route::post('/characters/{character}/preferred-class', [CharacterController::class, 'markPreferredClass'])->name('characters.preferred-class');
            Route::post('/characters/{character}/preferred-phantom-job', [CharacterController::class, 'markPreferredPhantomJob'])->name('characters.preferred-phantom-job');
            Route::post('/characters/xivauth', [CharacterController::class, 'fetchXIVAuthCharacters'])
                ->middleware('throttle:external.lookup')
                ->name('characters.xivauth');
            Route::post('/characters/xivauth/import', [CharacterController::class, 'importXIVAuthCharacter'])
                ->middleware('throttle:external.lookup')
                ->name('characters.xivauth.import');

            /*
            |--------------------------------------------------------------------------
            | Admin Surface
            |--------------------------------------------------------------------------
            */

            Route::prefix('admin')->group(function () {
                Route::prefix('events')->middleware(['admin', 'cache.headers:private;no_store'])->name('admin.events.')->controller(AdminSiteEventController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('/create', 'editor')->name('create');
                    Route::get('/groups', 'groups')->name('groups');
                    Route::get('/{siteEvent}/edit', 'editor')->whereNumber('siteEvent')->name('edit');
                    Route::middleware('throttle:admin.write')->group(function () {
                        Route::post('/', 'store')->name('store');
                        Route::put('/{siteEvent}', 'update')->whereNumber('siteEvent')->name('update');
                        Route::post('/{siteEvent}/{action}', 'transition')->whereNumber('siteEvent')->whereIn('action', ['publish', 'unpublish'])->name('transition');
                        Route::delete('/{siteEvent}', 'transition')->whereNumber('siteEvent')->defaults('action', 'delete')->name('destroy');
                    });
                });
                Route::prefix('forms')->middleware(['admin', 'cache.headers:private;no_store'])->name('admin.forms.')->group(function () {
                    Route::get('/', [\App\Http\Controllers\AdminSurveyFormController::class, 'index'])->name('index');
                    Route::get('/create', [\App\Http\Controllers\AdminSurveyFormController::class, 'create'])->name('create');
                    Route::post('/', [\App\Http\Controllers\AdminSurveyFormController::class, 'store'])->middleware('throttle:admin.write')->name('store');
                    Route::get('/{surveyForm:slug}/edit', [\App\Http\Controllers\AdminSurveyFormController::class, 'edit'])->name('edit');
                    Route::put('/{surveyForm:slug}', [\App\Http\Controllers\AdminSurveyFormController::class, 'update'])->middleware('throttle:admin.write')->name('update');
                    Route::post('/{surveyForm:slug}/{action}', [\App\Http\Controllers\AdminSurveyFormController::class, 'transition'])->where('action', 'publish|unpublish|open|close')->middleware('throttle:admin.write')->name('transition');
                    Route::get('/{surveyForm:slug}/responses', [\App\Http\Controllers\AdminSurveyFormController::class, 'responses'])->name('responses');
                    Route::get('/{surveyForm:slug}/responses/{surveyResponse}', [\App\Http\Controllers\AdminSurveyFormController::class, 'response'])->whereNumber('surveyResponse')->name('response');
                    Route::get('/{surveyForm:slug}/export', [\App\Http\Controllers\AdminSurveyFormController::class, 'export'])->middleware('throttle:admin.write')->name('export');
                });
                Route::prefix('changelog')->middleware('admin')->name('admin.changelog.')->group(function () {
                    Route::get('/', [\App\Http\Controllers\AdminChangelogController::class, 'index'])->name('index');
                    Route::get('/create', [\App\Http\Controllers\AdminChangelogController::class, 'create'])->name('create');
                    Route::post('/', [\App\Http\Controllers\AdminChangelogController::class, 'store'])->middleware('throttle:admin.write')->name('store');
                    Route::get('/{changelogEntry}/edit', [\App\Http\Controllers\AdminChangelogController::class, 'edit'])->whereNumber('changelogEntry')->name('edit');
                    Route::put('/{changelogEntry}', [\App\Http\Controllers\AdminChangelogController::class, 'update'])->middleware('throttle:admin.write')->whereNumber('changelogEntry')->name('update');
                    Route::post('/{changelogEntry}/publish', [\App\Http\Controllers\AdminChangelogController::class, 'publish'])->middleware('throttle:admin.write')->whereNumber('changelogEntry')->name('publish');
                    Route::post('/{changelogEntry}/unpublish', [\App\Http\Controllers\AdminChangelogController::class, 'unpublish'])->middleware('throttle:admin.write')->whereNumber('changelogEntry')->name('unpublish');
                });
                Route::get('/', [AdminController::class, 'index'])->middleware('admin')->name('admin.index');

                Route::prefix('approved-application-sites')->middleware(['admin', 'cache.headers:private;no_store'])->name('admin.application-sites.')->controller(AdminApprovedApplicationSiteController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('/', 'save')->middleware('throttle:admin.write')->name('store');
                    Route::put('/{site}', 'save')->whereNumber('site')->middleware('throttle:admin.write')->name('update');
                    Route::delete('/{site}', 'destroy')->whereNumber('site')->middleware('throttle:admin.write')->name('destroy');
                });
                // Admin dashboards and audit surfaces.
                Route::prefix('character-transfer')->name('admin.character-transfer.')->middleware(['admin', 'cache.headers:private;no_store'])->group(function () {
                    Route::get('/', [AdminCharacterTransferController::class, 'index'])->name('index');
                    Route::get('/characters', [AdminCharacterTransferController::class, 'characters'])->name('characters');
                    Route::get('/users', [AdminCharacterTransferController::class, 'users'])->name('users');
                    Route::post('/{character}', [AdminCharacterTransferController::class, 'store'])->whereNumber('character')->middleware('throttle:admin.write')->name('store');
                });
                Route::get('/character-data', [AdminController::class, 'characterData'])->name('admin.character-data');
                Route::get('/audit-log', [AdminController::class, 'auditLog'])->name('admin.audit-log');
                Route::get('/audit-log/{auditLog}', [AdminController::class, 'auditEvent'])->whereNumber('auditLog')->name('admin.audit-log.show');
                Route::get('/system-data', [AdminController::class, 'systemData'])->name('admin.system-data');
                Route::get('/fflogs-playground', [AdminFflogsPlaygroundController::class, 'index'])->name('admin.fflogs-playground.index');
                Route::post('/fflogs-playground/execute', [AdminFflogsPlaygroundController::class, 'execute'])->name('admin.fflogs-playground.execute');

                // System-wide notifications and temporary banners.
                Route::get('/system-notifications', [SystemNotificationController::class, 'index'])->name('admin.system-notifications.index');
                Route::post('/system-notifications/maintenance', [SystemNotificationController::class, 'storeMaintenance'])->name('admin.system-notifications.maintenance.store');
                Route::post('/system-notifications/announcements', [SystemNotificationController::class, 'storeAnnouncement'])->name('admin.system-notifications.announcements.store');
                Route::put('/system-notifications/banner', [SystemNotificationController::class, 'storeBanner'])->name('admin.system-notifications.banner.store');
                Route::delete('/system-notifications/banner', [SystemNotificationController::class, 'clearBanner'])->name('admin.system-notifications.banner.clear');

                // Group discovery curation.
                Route::get('/featured-groups', [FeaturedGroupController::class, 'index'])->name('admin.featured-groups.index');
                Route::post('/featured-groups', [FeaturedGroupController::class, 'store'])->name('admin.featured-groups.store');
                Route::put('/featured-groups/{featuredGroup}', [FeaturedGroupController::class, 'update'])->name('admin.featured-groups.update');
                Route::delete('/featured-groups/{featuredGroup}', [FeaturedGroupController::class, 'destroy'])->name('admin.featured-groups.destroy');

                // Authorized integration clients.
                Route::get('/integrations', [IntegrationClientController::class, 'index'])->name('admin.integrations.index');
                Route::post('/integrations', [IntegrationClientController::class, 'store'])->name('admin.integrations.store');
                Route::put('/integrations/{integrationClient}', [IntegrationClientController::class, 'update'])->name('admin.integrations.update');
                Route::post('/integrations/{integrationClient}/api-token', [IntegrationClientController::class, 'regenerateApiToken'])->name('admin.integrations.api-token.regenerate');
                Route::post('/integrations/{integrationClient}/webhook-secret', [IntegrationClientController::class, 'regenerateWebhookSecret'])->name('admin.integrations.webhook-secret.regenerate');
                Route::post('/integrations/{integrationClient}/healthcheck', [IntegrationClientController::class, 'runHealthcheck'])->name('admin.integrations.healthcheck.run');

                // Discord guild links.
                Route::get('/discord-guild-links', [AdminDiscordGuildIntegrationController::class, 'index'])->name('admin.discord-guild-links.index');
                Route::delete('/discord-guild-links/{discordGuildIntegration}', [AdminDiscordGuildIntegrationController::class, 'destroy'])->name('admin.discord-guild-links.destroy');

                // Account and group quota overrides.
                Route::get('/quotas', [AdminQuotaController::class, 'index'])->name('admin.quotas.index');
                Route::get('/quotas/subjects', [AdminQuotaController::class, 'subjects'])->name('admin.quotas.subjects');
                Route::post('/quotas', [AdminQuotaController::class, 'store'])->middleware('throttle:admin.write')->name('admin.quotas.store');
                Route::put('/quotas/{quotaOverride}', [AdminQuotaController::class, 'update'])->middleware('throttle:admin.write')->name('admin.quotas.update');
                Route::delete('/quotas/{quotaOverride}', [AdminQuotaController::class, 'destroy'])->middleware('throttle:admin.write')->name('admin.quotas.destroy');

                // Activity type administration.
                Route::get('/activity-types', [ActivityTypeController::class, 'index'])->name('admin.activity-types.index');
                Route::get('/activity-types/create', [ActivityTypeController::class, 'create'])->name('admin.activity-types.create');
                Route::post('/activity-types', [ActivityTypeController::class, 'store'])->name('admin.activity-types.store');
                Route::post('/activity-types/publish-all', [ActivityTypeController::class, 'publishAll'])->middleware('throttle:admin.write')->name('admin.activity-types.publish-all');
                Route::get('/activity-types/{activityType}/edit', [ActivityTypeController::class, 'edit'])->name('admin.activity-types.edit');
                Route::put('/activity-types/{activityType}', [ActivityTypeController::class, 'update'])->name('admin.activity-types.update');
                Route::post('/activity-types/{activityType}/clone', [ActivityTypeController::class, 'duplicate'])->name('admin.activity-types.clone');
                Route::post('/activity-types/{activityType}/publish', [ActivityTypeController::class, 'publish'])->name('admin.activity-types.publish');
                Route::delete('/activity-types/{activityType}', [ActivityTypeController::class, 'destroy'])->name('admin.activity-types.destroy');

                // Character definition administration.
                Route::redirect('/characters/definitions', '/admin/character-data')->name('admin.characters.definitions');
                Route::post('/characters/definitions', [AdminCharacterController::class, 'storeDefinition'])->name('admin.characters.definitions.store');
                Route::put('/characters/definitions/{definition}', [AdminCharacterController::class, 'updateDefinition'])->name('admin.characters.definitions.update');
                Route::delete('/characters/definitions/{definition}', [AdminCharacterController::class, 'destroyDefinition'])->name('admin.characters.definitions.destroy');
                Route::post('/characters/definitions/order', [AdminCharacterController::class, 'updateOrder'])->name('admin.characters.definitions.order');

                // Character class administration.
                Route::get('/character-classes', [CharacterClassController::class, 'index'])->name('admin.character-classes.index');
                Route::post('/character-classes', [CharacterClassController::class, 'store'])->name('admin.character-classes.store');
                Route::get('/character-classes/{characterClass}', [CharacterClassController::class, 'show'])->name('admin.character-classes.show');
                Route::put('/character-classes/{characterClass}', [CharacterClassController::class, 'update'])->name('admin.character-classes.update');
                Route::delete('/character-classes/{characterClass}', [CharacterClassController::class, 'destroy'])->name('admin.character-classes.destroy');

                // Phantom job administration.
                Route::get('/phantom-jobs', [PhantomJobController::class, 'index'])->name('admin.phantom-jobs.index');
                Route::post('/phantom-jobs', [PhantomJobController::class, 'store'])->name('admin.phantom-jobs.store');
                Route::get('/phantom-jobs/{phantomJob}', [PhantomJobController::class, 'show'])->name('admin.phantom-jobs.show');
                Route::put('/phantom-jobs/{phantomJob}', [PhantomJobController::class, 'update'])->name('admin.phantom-jobs.update');
                Route::delete('/phantom-jobs/{phantomJob}', [PhantomJobController::class, 'destroy'])->name('admin.phantom-jobs.destroy');

                // System data administration.
                Route::post('/raid-positions', [RaidPositionController::class, 'store'])->name('admin.raid-positions.store');
                Route::put('/raid-positions/{raidPosition}', [RaidPositionController::class, 'update'])->name('admin.raid-positions.update');
                Route::delete('/raid-positions/{raidPosition}', [RaidPositionController::class, 'destroy'])->name('admin.raid-positions.destroy');
                Route::post('/bozja-items', [BozjaItemController::class, 'store'])->name('admin.bozja-items.store');
                Route::put('/bozja-items/{bozjaItem}', [BozjaItemController::class, 'update'])->name('admin.bozja-items.update');
                Route::delete('/bozja-items/{bozjaItem}', [BozjaItemController::class, 'destroy'])->name('admin.bozja-items.destroy');
            });
        });
    });

Route::get('/{token}', [GroupInviteController::class, 'shortcut'])
    ->where('token', '[A-Za-z0-9]{1,10}')
    ->middleware('throttle:invite')
    ->name('groups.invites.shortcut');
