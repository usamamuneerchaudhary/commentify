<?php

use Livewire\Livewire;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comment as LivewireComment;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comments;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Like;
use Usamamuneerchaudhary\Commentify\Models\Comment;
use Usamamuneerchaudhary\Commentify\Models\User;

class DeletedCommentsTest extends TestCase
{
    use InteractsWithComments;

    public function test_a_deleted_comment_takes_its_replies_with_it_by_default(): void
    {
        $comment = $this->comment(['body' => 'Taken back']);
        $this->reply($comment);
        $comment->delete();

        Livewire::test(Comments::class, ['model' => $this->article])
            ->assertSee('(0)')
            ->assertDontSee(__('commentify::commentify.comments.deleted_placeholder'));
    }

    public function test_a_placeholder_keeps_the_replies_when_configured(): void
    {
        foreach (['eager', 'cte'] as $loader) {
            config(['commentify.deleted_comments' => 'placeholder', 'commentify.tree_loader' => $loader]);
            Comment::query()->forceDelete();
            $comment = $this->comment(['body' => 'Taken back']);
            $this->reply($comment, ['body' => 'Still useful']);
            $this->comment(['body' => 'Nobody answered this'])->delete();
            $comment->delete();

            Livewire::test(Comments::class, ['model' => $this->article])
                ->assertSee('(1)')
                ->assertSee(__('commentify::commentify.comments.deleted_placeholder'))
                ->assertDontSee('Taken back')
                ->assertDontSee('Nobody answered this');

            Livewire::test(LivewireComment::class, ['comment' => $comment->fresh()])
                ->assertDontSee('Taken back')
                ->assertDontSee($this->user->name)
                ->toggle('hasReplies')
                ->assertSee('Still useful');
        }
    }

    public function test_a_deleted_comment_whose_replies_all_wait_stays_hidden(): void
    {
        config(['commentify.deleted_comments' => 'placeholder', 'commentify.require_approval' => true]);
        $comment = $this->comment();
        $this->reply($comment, ['is_approved' => false]);
        $comment->delete();

        Livewire::test(Comments::class, ['model' => $this->article])->assertSee('(0)');
    }

    public function test_nothing_can_be_done_to_a_deleted_comment(): void
    {
        $comment = $this->comment(['body' => 'Gone']);
        $comment->delete();
        $reader = User::factory()->create();

        Livewire::actingAs($reader)->test(LivewireComment::class, ['comment' => $comment])
            ->set('replyState.body', 'Too late')->call('postReply')
            ->set('reportState.reason', 'spam')->call('reportComment');
        Livewire::actingAs($reader)->test(Like::class, ['comment' => $comment])->call('like');
        Livewire::actingAs($this->user)->test(LivewireComment::class, ['comment' => $comment])
            ->set('editState.body', 'Back again')->call('editComment');

        $this->assertSame(0, Comment::count());
        $this->assertSame(0, $comment->likes()->count() + $comment->reports()->count());
        $this->assertSame('Gone', Comment::withTrashed()->sole()->body);
    }
}
