<?php

namespace App\Http\Middleware;

use App\Models\GroupIntegration;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateGroupIntegration
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $key = $request->bearerToken() ?? '';
        if (! preg_match('/\Afp_(dev|live)_[A-Za-z0-9]{48}\z/D', $key, $matches)) {
            return $this->unauthenticated();
        }

        $development = $matches[1] === 'dev';
        $integration = GroupIntegration::query()
            ->where($development ? 'dev_key_hash' : 'prod_key_hash', hash('sha256', $key))
            ->when(! $development, fn ($query) => $query->where('mode', 'production'))
            ->first();
        if (! $integration) {
            return $this->unauthenticated();
        }
        if (! $integration->permits($scope)) {
            return response()->json(['message' => 'Missing integration permission.'], 403, ['Cache-Control' => 'private, no-store']);
        }

        $request->attributes->set('groupIntegration', $integration);
        $request->attributes->set('groupIntegrationSandbox', $development);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function unauthenticated(): Response
    {
        return response()->json(['message' => 'Invalid integration key.'], 401, [
            'WWW-Authenticate' => 'Bearer realm="Group API"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
