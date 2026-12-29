<?php

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Event;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Livewire\LivewireManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Usamamuneerchaudhary\Commentify\Events\CommentPosted;
use Usamamuneerchaudhary\Commentify\Events\CommentPosting;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comment as LivewireComment;
use Usamamuneerchaudhary\Commentify\Models\Comment;
use Usamamuneerchaudhary\Commentify\Models\User;

class EditingTest extends TestCase
{
    use InteractsWithComments;

    #[DataProvider('deletedCommentSettings')]
    public function test_the_text_of_a_deleted_comment_cannot_be_loaded_into_the_editor(string $setting): void
    {
        config(['commentify.deleted_comments' => $setting]);
        $comment = $this->comment(['body' => 'Taken back']);
        $this->reply($comment);
        $page = Livewire::actingAs($this->user)->test(LivewireComment::class, ['comment' => $comment]);
        $comment->delete();

        $page->set('isEditing', true)
            ->assertSet('isEditing', false)
            ->assertSet('editState.body', '');
    }

    public static function deletedCommentSettings(): array
    {
        return ['hide' => ['hide'], 'placeholder' => ['placeholder']];
    }

    public function test_only_the_author_can_open_the_editor(): void
    {
        $comment = $this->comment(['body' => 'Mine']);

        foreach ([null, User::factory()->create()] as $viewer) {
            $this->visitor($viewer)->test(LivewireComment::class, ['comment' => $comment])
                ->set('isEditing', true)
                ->assertSet('isEditing', false)
                ->assertSet('editState.body', '');
        }

        Livewire::actingAs($this->user)->test(LivewireComment::class, ['comment' => $comment])
            ->set('isEditing', true)
            ->assertSet('isEditing', true)
            ->assertSet('editState.body', 'Mine');
    }

    public function test_an_edited_comment_waits_for_approval_again(): void
    {
        config(['commentify.require_approval' => true]);
        $comment = $this->comment(['body' => 'Nice post']);

        $this->edit($comment, 'Buy pills')
            ->assertHasNoErrors()
            ->assertSet('commentNotice', __('commentify::commentify.comments.awaiting_approval'));

        $this->assertSame('Buy pills', $comment->fresh()->body);
        $this->assertFalse($comment->fresh()->isApproved());
    }

    public function test_saving_the_same_text_keeps_the_approval(): void
    {
        config(['commentify.require_approval' => true]);
        $comment = $this->comment(['body' => 'Nice post']);

        $this->edit($comment, 'Nice post')->assertSet('isEditing', false);

        $this->assertTrue($comment->fresh()->isApproved());
    }

    public function test_an_edit_keeps_the_approval_when_approval_is_off(): void
    {
        $comment = $this->comment(['body' => 'Nice post']);

        $this->edit($comment, 'Nicer post');

        $this->assertTrue($comment->fresh()->isApproved());
    }

    public function test_a_listener_can_approve_an_edit(): void
    {
        config(['commentify.require_approval' => true]);
        Event::listen(CommentPosting::class, function (CommentPosting $event): void {
            $event->comment->is_approved = true;
        });
        $comment = $this->comment();

        $this->edit($comment, 'From someone we trust')->assertSet('commentNotice', '');

        $this->assertTrue($comment->fresh()->isApproved());
    }

    public function test_a_listener_can_cancel_an_edit(): void
    {
        Event::listen(CommentPosting::class, fn (CommentPosting $event) => $event->cancel('This article is closed.'));
        $comment = $this->comment(['body' => 'Before']);

        $this->edit($comment, 'After')
            ->assertSet('isEditing', true)
            ->assertSet('editState.body', 'After')
            ->assertSee('This article is closed.');

        $this->assertSame('Before', $comment->fresh()->body);
    }

    public function test_an_edit_is_not_announced_as_a_new_comment(): void
    {
        Event::fake([CommentPosted::class]);

        $this->edit($this->comment(), 'Edited');

        Event::assertNotDispatched(CommentPosted::class);
    }

    public function test_a_read_only_thread_refuses_edits(): void
    {
        $comment = $this->comment(['body' => 'Before']);
        config(['commentify.read_only' => true]);

        $this->edit($comment, 'After');

        $this->assertSame('Before', $comment->fresh()->body);
    }

    public function test_edits_have_a_rate_limit_of_their_own(): void
    {
        config(['commentify.rate_limit.max_attempts' => 1]);
        $comment = $this->comment();

        $this->edit($comment, 'One')->assertHasNoErrors();
        $this->edit($comment, 'Two')->assertHasErrors('editState.body');
        Livewire::actingAs($this->user)->test(LivewireComment::class, ['comment' => $comment])
            ->set('replyState.body', 'A reply')->call('postReply')->assertHasNoErrors();

        $this->assertSame('One', $comment->fresh()->body);
        $this->assertSame(2, Comment::count());
    }

    private function edit(Comment $comment, string $body): Testable
    {
        return Livewire::actingAs($this->user)->test(LivewireComment::class, ['comment' => $comment->fresh()])
            ->set('isEditing', true)
            ->set('editState.body', $body)
            ->call('editComment');
    }

    private function visitor(?Authenticatable $viewer): LivewireManager
    {
        auth()->forgetGuards();

        return $viewer === null ? app('livewire') : Livewire::actingAs($viewer);
    }
}
