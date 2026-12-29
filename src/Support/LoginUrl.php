<?php

namespace Usamamuneerchaudhary\Commentify\Support;

use Symfony\Component\Routing\Exception\RouteNotFoundException;

final class LoginUrl
{
    /**
     * Named login route for the current page, or null when that route is not registered.
     */
    public static function url(?string $redirect = null): ?string
    {
        $name = config('commentify.login_route', 'login');

        if (! is_string($name) || $name === '') {
            return null;
        }

        try {
            return route($name, ['redirect' => $redirect ?? request()->url()]);
        } catch (RouteNotFoundException) {
            return null;
        }
    }
}
