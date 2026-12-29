<?php

namespace Usamamuneerchaudhary\Commentify\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;
use Usamamuneerchaudhary\Commentify\Database\Factories\CommentFactory;
use Usamamuneerchaudhary\Commentify\Events\CommentApproved;
use Usamamuneerchaudhary\Commentify\Models\Presenters\CommentPresenter;
use Usamamuneerchaudhary\Commentify\Scopes\CommentScopes;
use Usamamuneerchaudhary\Commentify\Scopes\HasLikes;
use Usamamuneerchaudhary\Commentify\Support\GuestAvatar;
use Usamamuneerchaudhary\Commentify\Support\IntegerAuthId;

/**
 * @property int $id
 * @property int|null $user_id
 * @property int|null $parent_id
 * @property string $body
 * @property bool $is_approved
 * @property string $commentable_type
 * @property int $commentable_id
 * @property string|null $guest_name
 * @property string|null $guest_email
 * @property string|null $ip
 * @property string|null $user_agent
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 * @property int $likes_count
 * @property-read Model|null $user
 * @property-read Comment|null $parent
 * @property-read Model|null $commentable
 * @property-read Collection<int, CommentReport> $reports
 */
class Comment extends Model
{
    use CommentScopes, HasFactory, HasLikes, SoftDeletes;

    /**
     * @var string
     */
    protected $table = 'comments';

    /**
     * @var string[]
     */
    protected $fillable = [
        'body',
        'is_approved',
        'pinned_at',
        'guest_name',
        'guest_email',
        'ip',
        'user_agent',
        'import_source',
        'import_id',
    ];

    /**
     * @var string[]
     */
    protected $casts = [
        'is_approved' => 'boolean',
        'pinned_at' => 'datetime',
    ];

    protected $withCount = [
        'likes',
    ];

    /**
     * Tell listeners when a waiting comment is approved, wherever that happens.
     */
    protected static function booted(): void
    {
        static::updated(function (Comment $comment): void {
            if ($comment->wasChanged('is_approved') && $comment->isApproved()) {
                event(new CommentApproved($comment));
            }
        });
    }

    /**
     * Display helper for this comment.
     */
    public function presenter(): CommentPresenter
    {
        return new CommentPresenter($this);
    }

    /**
     * Whether this comment is a top-level comment rather than a reply.
     */
    public function isParent(): bool
    {
        return is_null($this->parent_id);
    }

    /**
     * The account that wrote this comment.
     *
     * @return BelongsTo<Model, $this>
     */
    public function user(): BelongsTo
    {
        $model = config('commentify.user_model');

        if (! is_string($model) || ! is_a($model, Model::class, true)) {
            throw new \RuntimeException('commentify.user_model must be an Eloquent model class.');
        }

        return $this->belongsTo($model);
    }

    /**
     * The comment this one replies to.
     *
     * @return BelongsTo<Comment, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    /**
     * Replies to this comment, oldest first.
     *
     * @return HasMany<Comment, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Comment::class, 'parent_id')->oldest();
    }

    /**
     * Replies a visitor may see, oldest first. Waiting ones are left out while approval is on,
     * or as the caller asks.
     *
     * @return Collection<int, Comment>
     */
    public function visibleReplies(?bool $approvedOnly = null): Collection
    {
        if (! $this->relationLoaded('children')) {
            $this->load(['children' => fn ($query) => $query->with(['user', 'likes', 'children'])]);
        }

        if (! ($approvedOnly ?? config('commentify.require_approval', false))) {
            return $this->children;
        }

        return $this->children->filter(fn (Comment $reply): bool => $reply->isApproved())->values();
    }

    /**
     * The people this comment mentions, in the order it names them.
     *
     * @return Collection<int, Model>
     */
    public function mentionedUsers(): Collection
    {
        return $this->presenter()->mentionedUsers();
    }

    /**
     * The model this comment was left on.
     *
     * @return MorphTo<Model, $this>
     */
    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Reports filed against this comment.
     *
     * @return HasMany<CommentReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(CommentReport::class);
    }

    /**
     * Check if the current user/IP has already reported this comment
     */
    public function isReportedByCurrentUser(): bool
    {
        $query = $this->reports();

        $userId = IntegerAuthId::get();

        if ($userId !== null) {
            return $query->where('user_id', $userId)->exists();
        }

        $ip = request()->ip();
        $userAgent = request()->userAgent();

        if ($ip && $userAgent) {
            return $query->whereNull('user_id')
                ->where('ip', $ip)
                ->where('user_agent', $userAgent)
                ->exists();
        }

        return false;
    }

    /**
     * Check if the comment is approved
     */
    public function isApproved(): bool
    {
        return $this->is_approved === true;
    }

    /**
     * Check if the comment is pending approval
     */
    public function isPending(): bool
    {
        return $this->is_approved === false;
    }

    /**
     * Whether this comment is pinned to the top of its thread.
     */
    public function isPinned(): bool
    {
        return $this->pinned_at !== null;
    }

    /**
     * Whether a revision row exists for this comment.
     */
    public function isEdited(): bool
    {
        if (! Schema::hasTable('commentify_comment_revisions')) {
            return false;
        }

        return $this->getConnection()
            ->table('commentify_comment_revisions')
            ->where('comment_id', $this->getKey())
            ->exists();
    }

    /**
     * Whether a guest, rather than an account, wrote this comment.
     */
    public function isGuest(): bool
    {
        return $this->user_id === null;
    }

    /**
     * Name shown for the author, including guests.
     */
    public function authorName(): string
    {
        if ($this->isGuest()) {
            return (string) ($this->guest_name ?? 'Guest');
        }

        return (string) ($this->user?->name ?? 'Guest');
    }

    /**
     * Email stored for the author, when one exists.
     */
    public function authorEmail(): ?string
    {
        if ($this->isGuest()) {
            return $this->guest_email;
        }

        return $this->user?->email;
    }

    /**
     * Avatar URL for the author.
     */
    public function authorAvatar(int $size = 80): string
    {
        if (! $this->isGuest() && $this->user !== null && method_exists($this->user, 'avatar')) {
            return (string) $this->user->avatar();
        }

        if (config('commentify.guest.show_gravatar', true) && filled($this->guest_email)) {
            return GuestAvatar::url($this->guest_email, $size);
        }

        return GuestAvatar::url(null, $size);
    }

    /**
     * Create a new factory instance for comments.
     */
    protected static function newFactory(): CommentFactory
    {
        return CommentFactory::new();
    }
}
