<?php

namespace Usamamuneerchaudhary\Commentify\Support;

use Illuminate\Support\Facades\RateLimiter;

final class ActionLimit
{
    /**
     * Count one action for this visitor, by user or by IP address. False once they have used up the window.
     */
    public static function attempt(string $kind, int $max, int $decaySeconds): bool
    {
        return (bool) RateLimiter::attempt(
            "commentify:{$kind}:".(auth()->id() ?? request()->ip()),
            $max,
            fn (): bool => true,
            $decaySeconds,
        );
    }
}
