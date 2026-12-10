<?php

use App\Http\Middleware\ApplyLocale;
use App\Http\Middleware\AuthenticateIntegrationClient;
use App\Http\Middleware\AuthenticateIntegrationMember;
use App\Http\Middleware\EnsureAccountNotBanned;
use App\Http\Middleware\EnsureGroupDashboardAccess;
use App\Http\Middleware\EnsureWebsiteAdminAccess;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IntegrationApiContext;
use App\Http\Middleware\RestrictResourceHost;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SerializeActivityRosterMutation;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Session\TokenMismatchException;
use Laravel\Passport\Http\Middleware\CheckToken;
use Laravel\Passport\Http\Middleware\CheckTokenForAnyScope;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: [
            __DIR__.'/../routes/api.php',
            __DIR__.'/../routes/group_api.php',
            __DIR__.'/../routes/integration_members.php',
            __DIR__.'/../routes/xivplugin.php',
        ],
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustHosts();
        $middleware->prependToPriorityList(AuthenticatesRequests::class, RestrictResourceHost::class);
        $middleware->prependToPriorityList(ThrottleRequests::class, AuthenticateIntegrationMember::class);
        $middleware->prependToPriorityList(AuthenticateIntegrationMember::class, AuthenticateIntegrationClient::class);
        $middleware->prependToPriorityList(AuthenticateIntegrationClient::class, IntegrationApiContext::class);
        // Whitespace inside rich-text runs and code blocks is document content.
        $middleware->trimStrings(except: ['content.body.*.text', 'guide.*.text', 'translations.*.body.*.text', 'definition.intro.*.text']);

        $middleware->alias([
            'admin' => EnsureWebsiteAdminAccess::class,
            'group.dashboard.access' => EnsureGroupDashboardAccess::class,
            'integration.client' => AuthenticateIntegrationClient::class,
            'integration.member' => AuthenticateIntegrationMember::class,
            'scopes' => CheckToken::class,
            'scope' => CheckTokenForAnyScope::class,
            'roster.write' => SerializeActivityRosterMutation::class,
        ]);

        $middleware->web(append: [
            RestrictResourceHost::class,
            ApplyLocale::class,
            EnsureAccountNotBanned::class,
            HandleInertiaRequests::class,
            SecurityHeaders::class,
        ]);
        $middleware->api(append: [EnsureAccountNotBanned::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson());
        $exceptions->respond(function (Response $response) {
            if (request()->is('api/integrations/v1/*', 'api/group/v1/*')) {
                $response->headers->set('Cache-Control', 'private, no-store');
            }

            return $response;
        });
        $exceptions->dontFlash(['discord_user_id']);

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            // Unmatched routes never reach the web locale middleware.
            $candidates = [
                $request->hasSession() ? $request->session()->get('locale') : null,
                $request->cookie('locale'),
                $request->segment(1),
            ];
            foreach ($candidates as $locale) {
                if (in_array($locale, ApplyLocale::SUPPORTED_LOCALES, true)) {
                    app()->setLocale($locale);
                    break;
                }
            }

            return null;
        });

        $isAuthPath = static function (Request $request): bool {
            $segments = array_values(array_filter(explode('/', trim($request->path(), '/'))));
            $firstSegment = $segments[0] ?? null;

            if (in_array($firstSegment, ApplyLocale::SUPPORTED_LOCALES, true)) {
                array_shift($segments);
            }

            return ($segments[0] ?? null) === 'auth';
        };
        $rememberIntendedPath = static function (Request $request): void {
            $intended = $request->getRequestUri();

            if (is_string($intended) && str_starts_with($intended, '/')) {
                $request->session()->put('url.intended', $intended);
            }
        };

        $exceptions->render(function (AuthenticationException $exception, Request $request) use ($isAuthPath, $rememberIntendedPath) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => __('Unauthenticated.')], 401);
            }

            if (! $isAuthPath($request)) {
                $rememberIntendedPath($request);
            }

            return redirect()
                ->guest(route('login'))
                ->with('error', 'session_expired');
        });

        $exceptions->render(function (TokenMismatchException $exception, Request $request) use ($isAuthPath, $rememberIntendedPath) {
            if ($request->user() !== null && ! $isAuthPath($request)) {
                $rememberIntendedPath($request);
            }

            return redirect()
                ->guest(route('login'))
                ->with('error', 'session_expired');
        });
    })->create();
