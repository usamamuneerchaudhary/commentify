<?php

namespace Usamamuneerchaudhary\Commentify\Http\Livewire;

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Usamamuneerchaudhary\Commentify\Events\CommentLiked;
use Usamamuneerchaudhary\Commentify\Events\CommentUnliked;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Concerns\SendsGuestsToLogin;
use Usamamuneerchaudhary\Commentify\Models\Comment;
use Usamamuneerchaudhary\Commentify\Support\IntegerAuthId;

class Like extends Component
{
    use SendsGuestsToLogin;

    public $comment;

    public $count;

    /**
     * Store the comment and its current like count.
     */
    public function mount(Comment $comment): void
    {
        $this->comment = $comment;
        $this->count = $comment->likes_count;
    }

    /**
     * Read one commentify config value. Pro overrides this for per-thread settings.
     */
    public function commentSetting(string $key, mixed $default = null): mixed
    {
        return config('commentify.'.$key, $default);
    }

    /**
     * Whether likes are frozen because comments are read-only.
     */
    public function likesAreLocked(): bool
    {
        return (bool) $this->commentSetting('read_only', false);
    }

    /**
     * Whether this viewer may like the comment. An app's own comment policy decides when it has a like method.
     */
    public function viewerMayLike(): bool
    {
        if ($this->comment->trashed()) {
            return false;
        }

        $policy = Gate::getPolicyFor($this->comment);

        if ($policy !== null && method_exists($policy, 'like')) {
            return Gate::allows('like', $this->comment);
        }

        return auth()->check() || (bool) $this->commentSetting('guest_likes', true);
    }

    /**
     * Toggle the current viewer like and dispatch CommentLiked or CommentUnliked for a signed-in user.
     * Does nothing while comments are read-only, or for a viewer who may not like.
     */
    public function like(): void
    {
        if ($this->likesAreLocked() || ! $this->viewerMayLike()) {
            return;
        }

        $ip = request()->ip();
        $userAgent = request()->userAgent();
        if ($this->comment->isLiked()) {
            $this->comment->removeLike();

            $this->count--;

            if (($userId = IntegerAuthId::get()) !== null) {
                event(new CommentUnliked($this->comment, $userId));
            }
        } elseif (($userId = IntegerAuthId::get()) !== null) {
            $this->comment->likes()->create([
                'user_id' => $userId,
            ]);

            $this->count++;

            event(new CommentLiked($this->comment, $userId));
        } elseif ($ip && $userAgent) {
            $this->comment->likes()->create([
                'ip' => $ip,
                'user_agent' => $userAgent,
            ]);

            $this->count++;
        }
    }

    /**
     * Render the like button.
     */
    public function render(
    ): Factory|Application|View|\Illuminate\Contracts\Foundation\Application|null {
        $isReadOnly = $this->likesAreLocked();
        $mayLike = $isReadOnly || $this->viewerMayLike();

        return view('commentify::livewire.like', [
            'locked' => $isReadOnly || ! $mayLike,
            'needsLogin' => ! $isReadOnly && ! $mayLike && auth()->guest(),
            'lockedReason' => match (true) {
                $isReadOnly => __('commentify::commentify.comments.read_only_message'),
                $mayLike => null,
                auth()->guest() => __('commentify::commentify.comments.login_to_like'),
                default => __('commentify::commentify.comments.banned_message'),
            },
        ]);
    }
}
