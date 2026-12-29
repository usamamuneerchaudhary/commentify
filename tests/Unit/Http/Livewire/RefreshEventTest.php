<?php

use Livewire\Livewire;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comment as LivewireComment;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comments;
use Usamamuneerchaudhary\Commentify\Models\Comment;

class RefreshEventTest extends TestCase
{
    use InteractsWithComments;

    public function test_a_refresh_does_not_post_a_half_written_comment(): void
    {
        Livewire::actingAs($this->user)
            ->test(Comments::class, ['model' => $this->article])
            ->set('newCommentState.body', 'I was still typ')
            ->dispatch('refresh')
            ->assertHasNoErrors()
            ->assertSet('newCommentState.body', 'I was still typ');

        $this->assertSame(0, Comment::count());
    }

    public function test_a_refresh_does_not_post_a_half_written_reply(): void
    {
        $comment = $this->comment();

        Livewire::actingAs($this->user)
            ->test(LivewireComment::class, ['comment' => $comment])
            ->set('isReplying', true)
            ->set('replyState.body', 'I was still typ')
            ->dispatch('refresh')
            ->assertHasNoErrors()
            ->assertSet('replyState.body', 'I was still typ');

        $this->assertSame(1, Comment::count());
    }

    public function test_a_refresh_does_not_delete_the_comment(): void
    {
        $comment = $this->comment();

        Livewire::actingAs($this->user)
            ->test(LivewireComment::class, ['comment' => $comment])
            ->dispatch('refresh')
            ->assertHasNoErrors();

        $this->assertNotSoftDeleted($comment);
    }

    public function test_a_deleted_comment_leaves_the_list_on_refresh(): void
    {
        $comment = $this->comment(['body' => 'Soon gone']);
        $list = Livewire::actingAs($this->user)->test(Comments::class, ['model' => $this->article])->assertSee('(1)');

        Livewire::actingAs($this->user)
            ->test(LivewireComment::class, ['comment' => $comment])
            ->call('deleteComment')
            ->assertDispatched('refresh');

        $list->dispatch('refresh')->assertSee('(0)');
    }
}
