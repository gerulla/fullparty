<?php

namespace App\Services\Auth;

use App\Models\GuestAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

final class GuestAccountSession
{
    private const KEY = 'fullparty_guest_session';

    public function current(Request $request): ?GuestAccount
    {
        if ($request->user() || ! $request->hasSession()) {
            return null;
        }
        $key = $request->session()->get(self::KEY) ?? $request->cookie(self::KEY);

        return is_string($key) ? GuestAccount::where('token_hash', hash('sha256', $key))->whereNull('ended_at')->first() : null;
    }

    public function submissionKey(Request $request): string
    {
        if ($this->current($request)) {
            return $request->session()->get(self::KEY) ?? $request->cookie(self::KEY);
        }

        // Concurrent first submissions from this browser must create the same account.
        return hash_hmac('sha256', 'guest-account:'.$request->session()->getId(), config('app.key'));
    }

    public function remember(Request $request, string $key): void
    {
        if (! $request->session()->has(self::KEY)) {
            $request->session()->regenerate();
        }
        $request->session()->put(self::KEY, $key);
        Cookie::queue(Cookie::forever(self::KEY, $key, secure: config('session.secure') ?? $request->isSecure(), httpOnly: true, sameSite: 'lax'));
    }

    public function forget(Request $request): void
    {
        $request->session()->forget(self::KEY);
        Cookie::expire(self::KEY);
    }
}
