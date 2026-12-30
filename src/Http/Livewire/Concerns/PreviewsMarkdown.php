<?php

namespace Usamamuneerchaudhary\Commentify\Http\Livewire\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Usamamuneerchaudhary\Commentify\Models\Comment;
use Usamamuneerchaudhary\Commentify\Models\Presenters\CommentPresenter;
use Usamamuneerchaudhary\Commentify\Support\ActionLimit;

trait PreviewsMarkdown
{
    /**
     * The page and thread the draft is for. They decide who can be mentioned.
     *
     * @return array{?Model, ?string}
     */
    protected function mentionPlace(): array
    {
        return [null, null];
    }

    /**
     * Render a composer draft as sanitized HTML for the preview tab. Empty when previews are off, or for a
     * visitor who may not comment. A draft that is too long, or one preview too many, gets a message instead.
     */
    public function previewMarkdown(?string $body = ''): string
    {
        if (! $this->commentSetting('enable_markdown_preview', true) || Gate::denies('create', Comment::class)) {
            return '';
        }

        $max = (int) $this->commentSetting('max_length', 10000);

        if ($max > 0 && mb_strlen((string) $body) > $max) {
            return e(__('commentify::commentify.comments.preview_too_long', ['max' => $max]));
        }

        $isAllowed = ! $this->commentSetting('rate_limit.enabled', true) || ActionLimit::attempt(
            'preview',
            (int) $this->commentSetting('rate_limit.previews', 30),
            (int) $this->commentSetting('rate_limit.decay_seconds', 60),
        );

        [$page, $thread] = $this->mentionPlace();

        return $isAllowed
            ? CommentPresenter::preview((string) $body, $page, $thread, auth()->guest())
            : e(__('commentify::commentify.comments.preview_too_many'));
    }
}
