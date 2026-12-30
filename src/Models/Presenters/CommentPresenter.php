<?php

namespace Usamamuneerchaudhary\Commentify\Models\Presenters;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Usamamuneerchaudhary\Commentify\Commentify;
use Usamamuneerchaudhary\Commentify\Models\Comment;
use Usamamuneerchaudhary\Commentify\Support\MentionSearch;
use Usamamuneerchaudhary\Commentify\Support\UserProfileUrl;

class CommentPresenter
{
    /**
     * An @mention, but not the end of an email address or part of a path.
     */
    protected const MENTION = '/(?<![\pL\pN_@\/.])@('.MentionSearch::HANDLE.')/u';

    public Comment $comment;

    /**
     * Whether a guest writes this comment.
     */
    protected bool $isByGuest;

    /**
     * Wrap a comment so views can ask it for display values. A draft has no author yet, so its caller
     * says whether a guest writes it.
     */
    public function __construct(Comment $comment, ?bool $isByGuest = null)
    {
        $this->comment = $comment;
        $this->isByGuest = $isByGuest ?? $comment->isGuest();
    }

    /**
     * Render the comment body as sanitized HTML.
     */
    public function markdownBody(): HtmlString
    {
        return new HtmlString(app('markdown')->convertToHtml($this->comment->body));
    }

    /**
     * Render markdown to safe HTML and link the @mentions this writer may use, for the composer preview.
     * The page and thread are where the draft would be posted.
     */
    public static function preview(string $body, ?Model $page = null, ?string $thread = null, bool $byGuest = false): string
    {
        $html = (string) app('markdown')->convertToHtml($body);

        $draft = new Comment(['body' => $body]);
        $draft->commentable()->associate($page);
        $draft->thread = $thread;

        return (new self($draft, $byGuest))->replaceUserMentions($html);
    }

    /**
     * Human-readable time since the comment was created.
     */
    public function relativeCreatedAt(): mixed
    {
        return $this->comment->created_at->diffForHumans();
    }

    /**
     * Turn @mentions in the given text or HTML into profile links. Addresses, links, and code are left alone.
     */
    public function replaceUserMentions($text): array|string
    {
        [$parts, $handles] = $this->splitAtMentions((string) $text);
        $users = $this->resolveMentions($handles);

        foreach (array_keys($handles) as $index) {
            $parts[$index] = preg_replace_callback(
                self::MENTION,
                fn (array $match): string => $this->linkMention($match[1], $users),
                $parts[$index],
            );
        }

        return implode('', $parts);
    }

    /**
     * The people this comment mentions, in the order it names them.
     *
     * @return Collection<int, Model>
     */
    public function mentionedUsers(): Collection
    {
        [, $handles] = $this->splitAtMentions((string) $this->markdownBody());
        $users = $this->resolveMentions($handles);
        $mentioned = new Collection;

        foreach (array_merge([], ...$handles) as $handle) {
            foreach ($this->mentionCandidates($handle) as $candidate) {
                if (($user = $users[Str::lower($candidate)] ?? null) !== null) {
                    $mentioned->push($user);

                    break;
                }
            }
        }

        return $mentioned->unique()->values();
    }

    /**
     * Split HTML at its tags, and find the handles in each part where a mention counts.
     *
     * @return array{0: list<string>, 1: array<int, list<string>>}
     */
    protected function splitAtMentions(string $html): array
    {
        if (! str_contains($html, '@')) {
            return [[$html], []];
        }

        $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        $inside = 0;
        $handles = [];

        foreach ($parts as $index => $part) {
            if (preg_match('/^<(\/?)(?:a|code|pre)\b/i', $part, $tag) === 1) {
                $inside += $tag[1] === '/' ? -1 : 1;
            } elseif ($inside <= 0 && ! str_starts_with($part, '<') && preg_match_all(self::MENTION, $part, $matches) > 0) {
                $handles[$index] = $matches[1];
            }
        }

        return [$parts, $handles];
    }

    /**
     * @param  array<int, list<string>>  $handles
     * @return array<string, Model>
     */
    protected function resolveMentions(array $handles): array
    {
        $candidates = array_merge([], ...array_map($this->mentionCandidates(...), array_merge([], ...$handles)));

        if ($candidates === []) {
            return [];
        }

        return MentionSearch::resolve(
            array_values(array_unique($candidates)),
            $this->mentionPage(),
            $this->comment->thread ?? 'default',
            $this->isByGuest,
        );
    }

    /**
     * The page this comment is on, loaded only when it decides who can be mentioned.
     */
    protected function mentionPage(): ?Model
    {
        if (! Commentify::limitsMentions() && ! MentionSearch::onlyFindsCommenters($this->isByGuest)) {
            return null;
        }

        return $this->comment->loadMissing('commentable')->commentable;
    }

    /**
     * The handle, then shorter ones, so "@usama-thanks" can still mean usama.
     *
     * @return list<string>
     */
    protected function mentionCandidates(string $handle): array
    {
        $candidates = [$handle];

        while (preg_match('/^(.+)[.-][^.-]*$/u', $handle, $shorter) === 1) {
            $candidates[] = $handle = $shorter[1];
        }

        return $candidates;
    }

    /**
     * @param  array<string, Model>  $users
     */
    protected function linkMention(string $handle, array $users): string
    {
        foreach ($this->mentionCandidates($handle) as $candidate) {
            $user = $users[Str::lower($candidate)] ?? null;

            if ($user !== null && ($profileUrl = UserProfileUrl::for($user))) {
                return '<a href="'.e($profileUrl).'">@'.$candidate.'</a>'.mb_substr($handle, mb_strlen($candidate));
            }
        }

        return '@'.$handle;
    }
}
