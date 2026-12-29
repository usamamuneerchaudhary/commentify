<?php

namespace Usamamuneerchaudhary\Commentify\Filament\Concerns;

use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;
use Usamamuneerchaudhary\Commentify\Filament\CommentifyPlugin;

trait FollowsPluginAccess
{
    /**
     * Refuse every ability on this resource to a user the plugin turns away, then ask the policy as usual.
     */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        return CommentifyPlugin::allowsCurrentUser()
            ? parent::getAuthorizationResponse($action, $record)
            : Response::deny();
    }
}
