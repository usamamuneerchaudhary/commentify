<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Usamamuneerchaudhary\Commentify\Events\CommentApproved;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comment as LivewireComment;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comments;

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
}
