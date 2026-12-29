<?php

namespace Usamamuneerchaudhary\Commentify;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Usamamuneerchaudhary\Commentify\Models\Comment;

class Commentify
{
    protected static ?Closure $commentUrlResolver = null;

    protected static ?Closure $mentionLimit = null;

    /**
     * Register the callback that builds the page URL for a comment.
     */
    public static function resolveCommentUrlUsing(Closure $resolver): void
    {
        static::$commentUrlResolver = $resolver;
    }

    /**
     * Drop the comment URL resolver for this process.
     */
    public static function forgetCommentUrlResolver(): void
    {
        static::$commentUrlResolver = null;
    }

    /**
     * Limit who can be found and linked with an @mention, such as to active accounts.
     * The callback receives the user query. Pass null to lift the limit.
     *
     * @param  (Closure(Builder<Model>): mixed)|null  $limit
     */
    public static function limitMentionsUsing(?Closure $limit): void
    {
        static::$mentionLimit = $limit;
    }

    /**
     * Apply that limit to a user query.
     *
     * @param  Builder<Model>  $users
     * @return Builder<Model>
     */
    public static function mentionable(Builder $users): Builder
    {
        if (static::$mentionLimit !== null) {
            $users->where(function (Builder $query): void {
                call_user_func(static::$mentionLimit, $query);
            });
        }

        return $users;
    }

    /**
     * Build the comment URL, including the fragment notifications link to.
     */
    public static function commentUrl(Comment $comment, ?string $fragment = null): string
    {
        if (static::$commentUrlResolver !== null) {
            $url = call_user_func(static::$commentUrlResolver, $comment);
        } else {
            $commentable = $comment->commentable;

            if ($commentable !== null && method_exists($commentable, 'commentifyUrl')) {
                $url = $commentable->commentifyUrl();
            } else {
                $url = url()->previous() ?: url('/');
            }
        }

        $fragment ??= 'comment-'.$comment->id;

        return rtrim($url, '#').'#'.ltrim($fragment, '#');
    }
}
