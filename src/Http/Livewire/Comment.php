<?php

namespace Usamamuneerchaudhary\Commentify\Http\Livewire;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use Livewire\Component;
use Usamamuneerchaudhary\Commentify\Events\CommentReported;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Concerns\PostsGuestComments;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Concerns\PreviewsMarkdown;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Concerns\SavesComments;
use Usamamuneerchaudhary\Commentify\Models\CommentReport;
use Usamamuneerchaudhary\Commentify\Support\IntegerAuthId;
use Usamamuneerchaudhary\Commentify\Support\MentionSearch;

class Comment extends Component
{
    use AuthorizesRequests, PostsGuestComments, PreviewsMarkdown, SavesComments;

    public $comment;

    public $users = [];

    public $isReplying = false;

    public $hasReplies = false;

    public $showOptions = false;

    public $isEditing = false;

    public $isReporting = false;

    public $alreadyReported = false;

    public string $guest_name = '';

    public string $guest_email = '';

    public $reportState = [
        'reason' => '',
        'additional_details' => '',
    ];

    public $replyState = [
        'body' => '',
    ];

    public $editState = [
        'body' => '',
    ];

    protected $listeners = [
        'refresh' => '$refresh',
    ];

    protected $validationAttributes = [
        'replyState.body' => 'Reply',
        'editState.body' => 'Reply',
        'reportState.reason' => 'reason',
    ];

    /**
     * Copy the current body into the editor when editing starts. Closes it again for a deleted comment,
     * or for a viewer who may not edit this one.
     */
    public function updatedIsEditing($isEditing): void
    {
        if (! $isEditing) {
            return;
        }

        if ($this->comment->trashed() || Gate::denies('update', $this->comment)) {
            $this->isEditing = false;

            return;
        }

        $this->editState = [
            'body' => $this->comment->body,
        ];
    }

    /**
     * Authorize and save an edit of this comment. While approval is on, new text waits for a moderator again.
     * Does nothing for a deleted comment or while comments are read-only.
     *
     * @throws AuthorizationException
     */
    public function editComment(): void
    {
        if ($this->comment->trashed()) {
            return;
        }

        if ($this->refuseWhileReadOnly()) {
            return;
        }

        $this->authorize('update', $this->comment);
        $this->validate([
            'editState.body' => [...$this->commentBodyRules(), 'min:2'],
        ]);

        // Only the body. The browser can add any key it likes to a public array.
        $this->comment->body = $this->editState['body'];

        if ($this->comment->isDirty('body') && ! $this->saveEdit()) {
            return;
        }

        $this->isEditing = false;
        $this->showOptions = false;
    }

    /**
     * Save the new text. Returns false, with the stored text back on the comment, when a listener cancels it.
     */
    protected function saveEdit(): bool
    {
        $this->spendCommentRateLimit('editState.body', 'edit');

        if ($this->commentSetting('require_approval', false)) {
            $this->comment->is_approved = false;
        }

        if (! $this->saveUnlessCancelled($this->comment)) {
            $this->comment->refresh();

            return false;
        }

        $this->commentNotice = $this->comment->isPending() && $this->hidesWaitingComments()
            ? $this->postedMessage($this->comment)
            : '';

        return true;
    }

    /**
     * Authorize deletion of this comment and refresh the thread.
     *
     * @throws AuthorizationException
     */
    public function deleteComment(): void
    {
        $this->authorize('destroy', $this->comment);
        $this->comment->delete();
        $this->showOptions = false;
        $this->dispatch('refresh');
    }

    /**
     * Open the report form, or the already-reported state when this viewer has reported it.
     *
     * @return Factory|Application|View|\Illuminate\Contracts\Foundation\Application|null
     */
    public function showReportForm(): void
    {
        if ($this->comment->isReportedByCurrentUser()) {
            $this->alreadyReported = true;
            $this->isReporting = true;
        } else {
            $this->alreadyReported = false;
            $this->isReporting = true;
        }
        $this->showOptions = false;
    }

    /**
     * Read one commentify config value. Pro overrides this for per-thread settings.
     */
    public function commentSetting(string $key, mixed $default = null): mixed
    {
        return config('commentify.'.$key, $default);
    }

    /**
     * The replies this visitor may see. Protected, so the browser cannot call it for the stored rows.
     *
     * @return Collection<int, \Usamamuneerchaudhary\Commentify\Models\Comment>
     */
    protected function visibleReplies(): Collection
    {
        return $this->comment->visibleReplies($this->hidesWaitingComments());
    }

    /**
     * Render this comment, its actions, and its replies. Renders nothing while the comment waits for approval,
     * unless the viewer may edit it.
     */
    public function render(): Factory|Application|View|\Illuminate\Contracts\Foundation\Application|null
    {
        if ($this->comment->isPending() && $this->hidesWaitingComments() && Gate::denies('update', $this->comment)) {
            return view('commentify::livewire.comment-waiting');
        }

        return view('commentify::livewire.comment');
    }

    /**
     * Validate and store a reply when this comment is a parent.
     */
    public function postReply(): void
    {
        if ($this->refuseWhileReadOnly()) {
            return;
        }

        $this->authorize('create', \Usamamuneerchaudhary\Commentify\Models\Comment::class);

        if (! $this->comment->isParent() || $this->comment->trashed()) {
            return;
        }

        if ($this->commentTrapWasFilled()) {
            $this->closeReplyForm();

            return;
        }

        $rules = [
            'replyState.body' => $this->commentBodyRules(),
        ];

        if ($this->guestCommentsAllowed()) {
            $rules = array_merge($rules, $this->guestCommentRules());
        }

        $this->validate($rules);
        $this->spendCommentRateLimit('replyState.body');

        $reply = $this->comment->children()->make(['body' => $this->replyState['body']]);
        $this->associateCommentAuthor($reply);
        $reply->commentable()->associate($this->comment->commentable);

        // Set approval status based on config
        $reply->is_approved = ! $this->commentSetting('require_approval', false);

        if (! $this->persistComment($reply)) {
            return;
        }

        $this->closeReplyForm();
        $this->commentNotice = $reply->isPending() && $this->hidesWaitingComments() ? $this->postedMessage($reply) : '';
        $this->dispatch('refresh')->self();
    }

    /**
     * Empty the reply form and close it.
     */
    protected function closeReplyForm(): void
    {
        $this->replyState = [
            'body' => '',
        ];
        $this->resetGuestFields();
        $this->commentifyTrap = '';
        $this->isReplying = false;
        $this->showOptions = false;
    }

    /**
     * Insert the chosen mention into the reply or edit field.
     */
    public function selectUser($userName): void
    {
        if ($this->replyState['body']) {
            $this->replyState['body'] = MentionSearch::complete($this->replyState['body'], (string) $userName);
            $this->users = [];
        } elseif ($this->editState['body']) {
            $this->editState['body'] = MentionSearch::complete($this->editState['body'], (string) $userName);
            $this->users = [];
        }
    }

    /**
     * The page and thread a mention in a reply or an edit is written on.
     *
     * @return array{?Model, ?string}
     */
    protected function mentionPlace(): array
    {
        return [$this->comment->commentable, $this->comment->thread ?? 'default'];
    }

    /**
     * Search users for the @mention dropdown on this comment.
     */
    #[On('getUsers')]
    public function getUsers($searchTerm): void
    {
        $this->users = MentionSearch::search((string) $searchTerm, ...$this->mentionPlace());
    }

    /**
     * Whether this viewer may report the comment.
     */
    public function viewerMayReport(): bool
    {
        return $this->commentSetting('enable_reporting', true)
            && (auth()->check() || $this->commentSetting('guest_reports', true))
            && ! $this->comment->trashed();
    }

    /**
     * Store a report for this comment from the current viewer.
     */
    public function reportComment(): void
    {
        if (! $this->viewerMayReport()) {
            return;
        }

        // Check if user has already reported this comment
        if ($this->comment->isReportedByCurrentUser()) {
            session()->flash('message', __('commentify::commentify.comments.already_reported'));
            session()->flash('alertType', 'warning');
            $this->isReporting = false;
            $this->showOptions = false;

            return;
        }

        $reportReasons = config('commentify.report_reasons', ['spam', 'inappropriate', 'offensive', 'other']);

        $this->validate([
            'reportState.reason' => 'required|in:'.implode(',', $reportReasons),
            'reportState.additional_details' => 'nullable|max:500',
        ]);

        $this->spendCommentRateLimit('reportState.reason', 'report');

        $reason = $this->reportState['reason'];
        if (! empty($this->reportState['additional_details'])) {
            $reason .= ': '.$this->reportState['additional_details'];
        }

        $report = CommentReport::create([
            'comment_id' => $this->comment->id,
            'user_id' => auth()->id(),
            'ip' => IntegerAuthId::get() === null ? request()->ip() : null,
            'user_agent' => IntegerAuthId::get() === null ? request()->userAgent() : null,
            'reason' => $reason,
            'status' => 'pending',
        ]);

        event(new CommentReported($this->comment, $report));

        $this->reportState = ['reason' => '', 'additional_details' => ''];
        $this->isReporting = false;
        $this->alreadyReported = false;
        $this->showOptions = false;

        $this->commentNotice = __('commentify::commentify.comments.report_submitted');

        session()->flash('message', $this->commentNotice);
        session()->flash('alertType', 'success');
    }

    /**
     * Close the report form.
     */
    public function closeReportForm(): void
    {
        $this->isReporting = false;
        $this->alreadyReported = false;
    }
}
