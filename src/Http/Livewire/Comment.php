<?php

namespace Usamamuneerchaudhary\Commentify\Http\Livewire;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Component;
use Usamamuneerchaudhary\Commentify\Events\CommentPosted;
use Usamamuneerchaudhary\Commentify\Events\CommentReported;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Concerns\PostsGuestComments;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Concerns\PreviewsMarkdown;
use Usamamuneerchaudhary\Commentify\Models\CommentReport;

class Comment extends Component
{
    use AuthorizesRequests, PostsGuestComments, PreviewsMarkdown;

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

    protected $validationAttributes = [
        'replyState.body' => 'Reply',
        'editState.body' => 'Reply',
        'reportState.reason' => 'reason',
    ];

    /**
     * Copy the current body into the editor when editing starts.
     */
    public function updatedIsEditing($isEditing): void
    {
        if (! $isEditing) {
            return;
        }
        $this->editState = [
            'body' => $this->comment->body,
        ];
    }

    /**
     * Authorize and save an edit of this comment.
     *
     * @throws AuthorizationException
     */
    public function editComment(): void
    {
        $this->authorize('update', $this->comment);
        $this->validate([
            'editState.body' => 'required|min:2',
        ]);
        // Only the body. The browser can add any key it likes to a public array.
        $this->comment->update(['body' => $this->editState['body']]);
        $this->isEditing = false;
        $this->showOptions = false;
    }

    /**
     * Authorize deletion of this comment and refresh the thread.
     *
     * @throws AuthorizationException
     */
    #[On('refresh')]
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
     * Render this comment, its actions, and its replies.
     */
    public function render(): Factory|Application|View|\Illuminate\Contracts\Foundation\Application|null
    {
        return view('commentify::livewire.comment');
    }

    /**
     * Validate and store a reply when this comment is a parent.
     */
    #[On('refresh')]
    public function postReply(): void
    {
        if (config('commentify.read_only')) {
            session()->flash('message', __('commentify::commentify.comments.read_only_message'));
            session()->flash('alertType', 'warning');

            return;
        }

        $this->authorize('create', \Usamamuneerchaudhary\Commentify\Models\Comment::class);

        if (! $this->comment->isParent()) {
            return;
        }

        $rules = [
            'replyState.body' => 'required',
        ];

        if ($this->guestCommentsAllowed()) {
            $rules = array_merge($rules, $this->guestCommentRules());
        }

        $this->validate($rules);

        $reply = $this->comment->children()->make(['body' => $this->replyState['body']]);
        $this->associateCommentAuthor($reply);
        $reply->commentable()->associate($this->comment->commentable);

        // Set approval status based on config
        $reply->is_approved = ! config('commentify.require_approval', false);

        $reply->save();

        if (config('commentify.enable_notifications', false)) {
            event(new CommentPosted($reply));
        }

        $this->replyState = [
            'body' => '',
        ];
        $this->resetGuestFields();
        $this->isReplying = false;
        $this->showOptions = false;
        $this->dispatch('refresh')->self();
    }

    /**
     * Insert the chosen mention into the reply or edit field.
     */
    public function selectUser($userName): void
    {
        if ($this->replyState['body']) {
            $this->replyState['body'] = preg_replace('/@(\w+)$/', '@'.str_replace(' ', '_', Str::lower($userName)).' ',
                $this->replyState['body']);
            //            $this->replyState['body'] =$userName;
            $this->users = [];
        } elseif ($this->editState['body']) {
            $this->editState['body'] = preg_replace('/@(\w+)$/', '@'.str_replace(' ', '_', Str::lower($userName)).' ',
                $this->editState['body']);
            $this->users = [];
        }
    }

    /**
     * Search users for the @mention dropdown on this comment.
     */
    #[On('getUsers')]
    public function getUsers($searchTerm): void
    {
        if (! empty($searchTerm)) {
            $this->users = config('commentify.user_model')::where('name', 'like', '%'.$searchTerm.'%')->take(5)->get();
        } else {
            $this->users = [];
        }
    }

    /**
     * Store a report for this comment from the current viewer.
     */
    public function reportComment(): void
    {
        if (! config('commentify.enable_reporting', true)) {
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

        $reason = $this->reportState['reason'];
        if (! empty($this->reportState['additional_details'])) {
            $reason .= ': '.$this->reportState['additional_details'];
        }

        $report = CommentReport::create([
            'comment_id' => $this->comment->id,
            'user_id' => auth()->id(),
            'ip' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'reason' => $reason,
            'status' => 'pending',
        ]);

        if (config('commentify.enable_notifications', false)) {
            event(new CommentReported($this->comment, $report));
        }

        $this->reportState = ['reason' => '', 'additional_details' => ''];
        $this->isReporting = false;
        $this->alreadyReported = false;
        $this->showOptions = false;

        session()->flash('message', __('commentify::commentify.comments.report_submitted'));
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
