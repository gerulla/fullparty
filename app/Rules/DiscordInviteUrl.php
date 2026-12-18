<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class DiscordInviteUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $parts = is_string($value) ? parse_url($value) : false;
        $host = strtolower($parts['host'] ?? '');
        $path = trim($parts['path'] ?? '', '/');
        $valid = match ($host) {
            'discord.gg', 'www.discord.gg' => preg_match('/^[A-Za-z0-9-]+$/', $path),
            'discord.com', 'www.discord.com', 'discordapp.com', 'www.discordapp.com', 'ptb.discord.com', 'canary.discord.com' => preg_match('#^invite/[A-Za-z0-9-]+$#', $path),
            default => false,
        };
        if (! $valid) {
            $fail(__('errors.the_discord_invite_must_be_a_valid_discord_invite_url'));
        }
    }
}
