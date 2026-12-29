<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Usamamuneerchaudhary\Commentify\Events\CommentApproved;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comment as LivewireComment;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comments;

class ApprovedOnlyComments extends Comments
{
    protected function hidesWaitingComments(): bool
    {
        return true;
    }
}

class ApprovedOnlyComment extends LivewireComment
{
    protected function hidesWaitingComments(): bool
    {
        return true;
    }
}

class ApprovalTest extends TestCase
{
    use InteractsWithComments;

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);

        parent::tearDown();
    }

    public function test_opening_the_replies_leaves_out_pending_ones(): void
    {
        config(['commentify.require_approval' => true]);
        $comment = $this->comment();
        $this->reply($comment, ['body' => 'Checked already']);
        $this->reply($comment, ['body' => 'Still waiting', 'is_approved' => false]);

        Livewire::test(LivewireComment::class, ['comment' => $comment])
            ->assertSee('(1)')
            ->toggle('hasReplies')
            ->assertSee('Checked already')
            ->assertDontSee('Still waiting');
    }

    public function test_every_reply_shows_when_approval_is_off(): void
    {
        $comment = $this->comment();
        $this->reply($comment, ['body' => 'Never approved', 'is_approved' => false]);

        Livewire::test(LivewireComment::class, ['comment' => $comment])
            ->toggle('hasReplies')
            ->assertSee('Never approved');
    }

    public function test_replies_open_while_lazy_loading_is_prevented(): void
    {
        $comment = $this->comment();
        $this->reply($comment, ['body' => 'First reply']);
        $this->reply($comment, ['body' => 'Second reply']);
        Model::preventLazyLoading();

        Livewire::test(LivewireComment::class, ['comment' => $comment->fresh()])
            ->toggle('hasReplies')
            ->assertSee('First reply')
            ->assertSee('Second reply');
    }

    public function test_the_writer_is_told_that_their_comment_waits_for_approval(): void
    {
        config(['commentify.require_approval' => true]);

        Livewire::actingAs($this->user)
            ->test(Comments::class, ['model' => $this->article])
            ->set('newCommentState.body', 'Please check me')
            ->call('postComment')
            ->assertSee(__('commentify::commentify.comments.awaiting_approval'));
    }

    public function test_approving_a_comment_dispatches_an_event_once(): void
    {
        Event::fake([CommentApproved::class]);
        $comment = $this->comment(['is_approved' => false]);
        Event::assertNotDispatched(CommentApproved::class);

        $comment->update(['is_approved' => true]);
        $comment->update(['body' => 'Edited later']);

        Event::assertDispatchedTimes(CommentApproved::class, 1);
        Event::assertDispatched(CommentApproved::class, fn (CommentApproved $event): bool => $event->comment->is($comment));
    }

    #[DataProvider('loaders')]
    public function test_a_component_can_hide_waiting_comments_while_approval_is_off(string $loader): void
    {
        config(['commentify.tree_loader' => $loader, 'commentify.deleted_comments' => 'placeholder']);
        $comment = $this->comment(['body' => 'Fine']);
        $this->reply($comment, ['body' => 'Waiting reply', 'is_approved' => false]);
        $this->comment(['body' => 'Waiting comment', 'is_approved' => false]);
        $removed = $this->comment(['body' => 'Removed']);
        $this->reply($removed, ['body' => 'Also waiting', 'is_approved' => false]);
        $removed->delete();

        Livewire::test(ApprovedOnlyComments::class, ['model' => $this->article])
            ->assertSee('Fine')
            ->assertSee('(1)')
            ->assertDontSee('Waiting comment')
            ->assertDontSee(__('commentify::commentify.comments.view_replies', ['count' => 1]));
        Livewire::test(ApprovedOnlyComment::class, ['comment' => $comment->fresh()])
            ->set('hasReplies', true)
            ->assertDontSee('Waiting reply');
    }

    public function test_an_open_page_does_not_show_an_edit_that_waits(): void
    {
        config(['commentify.require_approval' => true]);
        $comment = $this->comment();
        $visitor = Livewire::test(LivewireComment::class, ['comment' => $comment]);
        $comment->fresh()->forceFill(['body' => 'Changed since', 'is_approved' => false])->saveQuietly();

        $visitor->call('$refresh')->assertDontSee('Changed since');

        $this->actingAs($comment->user);
        Livewire::test(LivewireComment::class, ['comment' => $comment->fresh()])->assertSee('Changed since');
    }

    public function test_the_browser_cannot_ask_for_the_reply_rows(): void
    {
        $comment = $this->comment();
        $this->reply($comment, ['guest_email' => 'secret@example.com']);

        $this->expectException(MethodNotFoundException::class);

        Livewire::test(LivewireComment::class, ['comment' => $comment])->call('visibleReplies');
    }

    public static function loaders(): array
    {
        return ['eager' => ['eager'], 'cte' => ['cte']];
    }
}
