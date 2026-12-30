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
     * Limit who can be found and linked with an @mention, such as to active accounts or the team behind a page.
     * The callback receives the user query, the page, and the thread name. The page is null when it is not known.
     * Pass null to lift the limit.
     *
     * @param  (Closure(Builder<Model>, ?Model, ?string): mixed)|null  $limit
     */
    public static function limitMentionsUsing(?Closure $limit): void
    {
        static::$mentionLimit = $limit;
    }

    /**
     * Whether an app limits who can be mentioned.
     */
    public static function limitsMentions(): bool
    {
        return static::$mentionLimit !== null;
    }

    /**
     * Apply that limit to a user query.
     *
     * @param  Builder<Model>  $users
     * @return Builder<Model>
     */
    public static function mentionable(Builder $users, ?Model $page = null, ?string $thread = null): Builder
    {
        if (static::$mentionLimit !== null) {
            $users->where(function (Builder $query) use ($page, $thread): void {
                call_user_func(static::$mentionLimit, $query, $page, $thread);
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
