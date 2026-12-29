<?php

namespace Usamamuneerchaudhary\Commentify\Http\Livewire\Concerns;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Usamamuneerchaudhary\Commentify\Events\CommentPosted;
use Usamamuneerchaudhary\Commentify\Events\CommentPosting;
use Usamamuneerchaudhary\Commentify\Models\Comment;

/**
 * The checks and events that a comment and a reply share.
 */
trait SavesComments
{
    /**
     * Honeypot. People never see the field, so only a bot fills it in.
     */
    public string $commentifyTrap = '';

    /**
     * What the visitor is told after a comment, a reply, or a report. Unlike a flash message, it stays
     * when something else on the page updates.
     */
    public string $commentNotice = '';

    /**
     * How many comments a visitor may post inside the rate-limit window.
     */
    protected function commentRateLimitMax(): int
    {
        return (int) $this->commentSetting('rate_limit.max_attempts', 5);
    }

    /**
     * Whether the hidden field came back filled in.
     */
    protected function commentTrapWasFilled(): bool
    {
        return $this->commentSetting('honeypot', true) && $this->commentifyTrap !== '';
    }

    /**
     * Validation rules every comment body follows, for new comments, replies, and edits.
     *
     * @return list<string>
     */
    protected function commentBodyRules(): array
    {
        $max = (int) $this->commentSetting('max_length', 10000);

        return $max > 0 ? ['required', 'string', 'max:'.$max] : ['required', 'string'];
    }

    /**
     * Count this against the visitor's limit, or refuse it with an error on the given field.
     * Comments and replies count together. Edits and reports each have a count of their own.
     *
     * @throws ValidationException
     */
    protected function spendCommentRateLimit(string $field, string $kind = 'post'): void
    {
        if (! $this->commentSetting('rate_limit.enabled', true)) {
            return;
        }

        $key = "commentify:{$kind}:".(auth()->id() ?? request()->ip());

        if (RateLimiter::tooManyAttempts($key, $this->commentRateLimitMax())) {
            throw ValidationException::withMessages([
                $field => __('commentify::commentify.comments.too_many_comments', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        $this->commentNotice = '';
        RateLimiter::hit($key, (int) $this->commentSetting('rate_limit.decay_seconds', 60));
    }

    /**
     * Flash the read-only message and return true while comments are read-only.
     */
    protected function refuseWhileReadOnly(): bool
    {
        if (! $this->commentSetting('read_only', false)) {
            return false;
        }

        session()->flash('message', __('commentify::commentify.comments.read_only_message'));
        session()->flash('alertType', 'warning');

        return true;
    }

    /**
     * Save a new comment or reply, then dispatch CommentPosted. Returns false when it was not saved.
     */
    protected function persistComment(Comment $comment): bool
    {
        if (! $this->saveUnlessCancelled($comment)) {
            return false;
        }

        event(new CommentPosted($comment));

        return true;
    }

    /**
     * Dispatch CommentPosting, then save. Returns false with a flash message when a listener cancels
     * or the save fails.
     */
    protected function saveUnlessCancelled(Comment $comment): bool
    {
        $posting = new CommentPosting($comment);
        event($posting);

        if ($posting->isCancelled() || ! $comment->save()) {
            session()->flash('message', $posting->reason ?: __('commentify::commentify.comments.read_only_message'));
            session()->flash('alertType', 'warning');

            return false;
        }

        return true;
    }

    /**
     * Whether waiting comments and replies stay out of the thread. Pro also hides the ones its spam filter holds.
     */
    protected function hidesWaitingComments(): bool
    {
        return (bool) $this->commentSetting('require_approval', false);
    }

    /**
     * What the writer is told after posting.
     */
    protected function postedMessage(Comment $comment): string
    {
        return $comment->isApproved() || ! $this->hidesWaitingComments()
            ? __('commentify::commentify.comments.posted')
            : __('commentify::commentify.comments.awaiting_approval');
    }
}
