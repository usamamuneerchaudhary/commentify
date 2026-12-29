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
use Usamamuneerchaudhary\Commentify\Support\ActionLimit;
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
     * Does nothing while comments are read-only, for a viewer who may not like, or past a limit.
     */
    public function like(): void
    {
        if ($this->likesAreLocked() || ! $this->viewerMayLike() || ! $this->withinLikeRateLimit()) {
            return;
        }

        $change = $this->comment->getConnection()->transaction(function (): int {
            Comment::query()->whereKey($this->comment->getKey())->lockForUpdate()->first();
            $this->comment->unsetRelation('likes');

            return $this->comment->isLiked() ? -(int) $this->comment->removeLike() : $this->addLike();
        });

        $this->count += $change;

        if ($change === 0 || ($userId = IntegerAuthId::get()) === null) {
            return;
        }

        event($change > 0 ? new CommentLiked($this->comment, $userId) : new CommentUnliked($this->comment, $userId));
    }

    /**
     * Store the like and return 1, or return 0 for a guest who cannot be told apart or whose address
     * has left enough likes on this comment.
     */
    protected function addLike(): int
    {
        if (($userId = IntegerAuthId::get()) !== null) {
            $this->comment->likes()->create(['user_id' => $userId]);

            return 1;
        }

        $ip = request()->ip();
        $userAgent = request()->userAgent();

        if (! $ip || ! $userAgent || (auth()->guest() && $this->guestLikesAreUsedUp($ip))) {
            return 0;
        }

        $this->comment->likes()->create(['ip' => $ip, 'user_agent' => $userAgent]);

        return 1;
    }

    /**
     * Whether this address has already left as many guest likes on the comment as it may.
     */
    protected function guestLikesAreUsedUp(string $ip): bool
    {
        $max = (int) $this->commentSetting('guest_likes_per_ip', 5);

        return $max > 0 && $this->comment->likes()->whereNull('user_id')->forIp($ip)->count() >= $max;
    }

    /**
     * Count this press of the button. False once the viewer has used up the window.
     */
    protected function withinLikeRateLimit(): bool
    {
        return ! $this->commentSetting('rate_limit.enabled', true) || ActionLimit::attempt(
            'like',
            (int) $this->commentSetting('rate_limit.likes', 30),
            (int) $this->commentSetting('rate_limit.decay_seconds', 60),
        );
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
