<?php

use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Usamamuneerchaudhary\Commentify\Events\CommentLiked;
use Usamamuneerchaudhary\Commentify\Events\CommentPosted;
use Usamamuneerchaudhary\Commentify\Events\CommentPosting;
use Usamamuneerchaudhary\Commentify\Events\CommentReported;
use Usamamuneerchaudhary\Commentify\Events\CommentUnliked;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comment as LivewireComment;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comments;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Like;
use Usamamuneerchaudhary\Commentify\Models\Comment;
use Usamamuneerchaudhary\Commentify\Models\User;

class CommentEventsTest extends TestCase
{
    use InteractsWithComments;

    public function test_events_are_dispatched_while_notifications_are_off(): void
    {
        config(['commentify.enable_notifications' => false]);
        Event::fake([CommentPosted::class, CommentLiked::class, CommentUnliked::class, CommentReported::class]);
        $comment = $this->comment();
        $reader = User::factory()->create();

        Livewire::actingAs($this->user)->test(Comments::class, ['model' => $this->article])
            ->set('newCommentState.body', 'Hello')->call('postComment');
        Livewire::actingAs($this->user)->test(LivewireComment::class, ['comment' => $comment])
            ->set('replyState.body', 'Hello back')->call('postReply');
        Event::assertDispatchedTimes(CommentPosted::class, 2);

        $like = Livewire::actingAs($reader)->test(Like::class, ['comment' => $comment])->call('like');
        Event::assertDispatched(CommentLiked::class, fn (CommentLiked $event): bool => $event->userId === $reader->id);
        Event::assertNotDispatched(CommentUnliked::class);

        $like->call('like');
        Event::assertDispatched(CommentUnliked::class, fn (CommentUnliked $event): bool => $event->userId === $reader->id);

        Livewire::actingAs($reader)->test(LivewireComment::class, ['comment' => $comment])
            ->set('reportState.reason', 'spam')->call('reportComment');
        Event::assertDispatched(CommentReported::class);
    }

    public function test_a_listener_can_cancel_a_reply(): void
    {
        Event::listen(CommentPosting::class, fn (CommentPosting $event) => $event->cancel('Not today'));
        $comment = $this->comment();

        Livewire::actingAs($this->user)
            ->test(LivewireComment::class, ['comment' => $comment])
            ->set('isReplying', true)
            ->set('replyState.body', 'Buy pills')
            ->call('postReply')
            ->assertSet('replyState.body', 'Buy pills')
            ->assertSee('Not today');

        $this->assertSame(1, Comment::count());
    }

    public function test_a_listener_can_decide_whether_a_reply_is_approved(): void
    {
        config(['commentify.require_approval' => true]);
        Event::listen(CommentPosting::class, fn (CommentPosting $event) => $event->comment->is_approved = true);
        $comment = $this->comment();

        Livewire::actingAs($this->user)->test(LivewireComment::class, ['comment' => $comment])
            ->set('replyState.body', 'Trusted')->call('postReply');

        $this->assertTrue($comment->children()->sole()->isApproved());
    }
}
