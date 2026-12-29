<?php

namespace Usamamuneerchaudhary\Commentify\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;
use Usamamuneerchaudhary\Commentify\Filament\CommentifyPlugin;

trait ChecksPluginAccess
{
    /**
     * Hide this relation manager from a user the plugin turns away, then ask the policy as usual.
     */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return CommentifyPlugin::allowsCurrentUser() && parent::canViewForRecord($ownerRecord, $pageClass);
    }
}
