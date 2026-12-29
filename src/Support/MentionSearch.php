<?php

namespace Usamamuneerchaudhary\Commentify\Support;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Usamamuneerchaudhary\Commentify\Commentify;

class MentionSearch
{
    /**
     * A handle: words, with single dots or dashes inside.
     */
    public const HANDLE = '[\pL\pN_]+(?:[.-][\pL\pN_]+)*';

    /**
     * People for the mention list. Empty for a short term, for a visitor who may not comment,
     * and once they have searched too often.
     *
     * @return Collection<int, Model>
     */
    public static function search(string $term): Collection
    {
        $term = trim($term);

        if (mb_strlen($term) < (int) config('commentify.mentions.min_length', 2)) {
            return new Collection;
        }

        if (auth()->guest() && ! config('commentify.allow_guests', false)) {
            return new Collection;
        }

        $isAllowed = RateLimiter::attempt(
            'commentify:mentions:'.(auth()->id() ?? request()->ip()),
            (int) config('commentify.mentions.throttle_attempts', 20),
            fn (): bool => true,
            (int) config('commentify.mentions.throttle_decay_seconds', 60),
        );

        return $isAllowed ? self::defaultQuery($term) : new Collection;
    }

    /**
     * Users whose handle or name matches the mention term, with LIKE wildcards escaped.
     *
     * @return Collection<int, Model>
     */
    public static function defaultQuery(string $term): Collection
    {
        $like = '%'.self::escapeLike($term).'%';
        $query = Commentify::mentionable(self::userModel()::query());
        $columns = array_unique([self::handleColumn() ?? 'name', 'name']);

        return $query
            ->where(function ($query) use ($columns, $like): void {
                foreach ($columns as $column) {
                    $query->orWhereRaw($query->getGrammar()->wrap($column).' like ? escape ?', [$like, '\\']);
                }
            })
            ->orderBy($columns[0])
            ->limit(5)
            ->get();
    }

    /**
     * What is written after the @ for this user: their handle column when one is configured,
     * otherwise their name in lower case with underscores for spaces.
     */
    public static function handleFor(Model $user): string
    {
        $column = self::handleColumn();

        return $column === null
            ? self::nameToHandle((string) $user->getAttribute('name'))
            : (string) $user->getAttribute($column);
    }

    /**
     * Finish the @mention at the end of a text with the chosen person.
     */
    public static function complete(string $body, string $chosen): string
    {
        $handle = self::handleColumn() === null ? self::nameToHandle($chosen) : $chosen;

        return preg_replace_callback('/@[\pL\pN_.-]+$/u', fn (): string => "@{$handle} ", $body) ?? $body;
    }

    /**
     * The users behind these handles, keyed by handle in lower case. Takes one query.
     *
     * @param  list<string>  $handles
     * @return array<string, Model>
     */
    public static function resolve(array $handles): array
    {
        if ($handles === []) {
            return [];
        }

        $column = self::handleColumn();
        $query = Commentify::mentionable(self::userModel()::query());

        if ($column !== null) {
            $query->whereIn($column, $handles);
        } else {
            $names = collect($handles)
                ->map(fn (string $handle): string => Str::lower($handle))
                ->flatMap(fn (string $handle): array => [$handle, str_replace('_', ' ', $handle)])
                ->unique()
                ->values();
            $query->whereRaw(
                'lower('.$query->getGrammar()->wrap('name').') in ('.$names->map(fn (): string => '?')->implode(', ').')',
                $names->all(),
            );
        }

        $users = [];

        foreach ($query->orderBy($query->getModel()->getKeyName())->get() as $user) {
            $users[Str::lower(self::handleFor($user))] ??= $user;
        }

        return $users;
    }

    /**
     * Escape backslashes and LIKE wildcards so the term is matched literally.
     */
    public static function escapeLike(string $term): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
    }

    /**
     * The configured handle column, or null when names are used.
     */
    protected static function handleColumn(): ?string
    {
        return config('commentify.mentions.handle_column') ?: null;
    }

    /**
     * Turn a display name into the form used after an @.
     */
    protected static function nameToHandle(string $name): string
    {
        return str_replace(' ', '_', Str::lower($name));
    }

    /**
     * The configured user model.
     *
     * @return class-string<Model>
     */
    protected static function userModel(): string
    {
        return config('commentify.user_model');
    }
}
