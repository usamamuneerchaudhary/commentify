<?php

use Illuminate\Support\Facades\Event;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Usamamuneerchaudhary\Commentify\Events\CommentApproved;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comment as CommentComponent;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comments;
use Usamamuneerchaudhary\Commentify\Models\Comment;

/**
 * A browser can send any key in a public array. Only the body may reach the model.
 */
class TamperedStateTest extends TestCase
{
    use InteractsWithComments;

    private const array EXTRA = [
        'is_approved' => true,
        'guest_name' => 'Someone Else',
        'guest_email' => 'someone@example.com',
        'ip' => '203.0.113.9',
        'user_agent' => 'Made up',
        'import_source' => 'disqus',
        'import_id' => '99',
        'user_id' => 999,
    ];

    public function test_an_edit_changes_only_the_body(): void
    {
        Event::fake([CommentApproved::class]);
        $comment = $this->comment(['is_approved' => false]);

        Livewire::actingAs($this->user)->test(CommentComponent::class, ['comment' => $comment])
            ->set('editState', ['body' => 'Edited body', ...self::EXTRA])
            ->call('editComment')
            ->assertHasNoErrors();

        $this->assertOnlyBody($comment->fresh(), 'Edited body');
        $this->assertFalse($comment->fresh()->isApproved());
        Event::assertNotDispatched(CommentApproved::class);
    }

    public function test_a_reply_takes_only_the_body(): void
    {
        config(['commentify.require_approval' => true]);
        $comment = $this->comment(['is_approved' => false]);

        Livewire::actingAs($this->user)->test(CommentComponent::class, ['comment' => $comment])
            ->set('replyState', ['body' => 'A reply', ...self::EXTRA])
            ->call('postReply')
            ->assertHasNoErrors();

        $reply = Comment::query()->where('parent_id', $comment->id)->sole();
        $this->assertOnlyBody($reply, 'A reply');
        $this->assertFalse($reply->isApproved());
    }

    public function test_a_new_comment_takes_only_the_body(): void
    {
        config(['commentify.require_approval' => true]);

        Livewire::actingAs($this->user)->test(Comments::class, ['model' => $this->article])
            ->set('newCommentState', ['body' => 'A comment', ...self::EXTRA])
            ->call('postComment')
            ->assertHasNoErrors();

        $comment = Comment::query()->sole();
        $this->assertOnlyBody($comment, 'A comment');
        $this->assertFalse($comment->isApproved());
    }

    private function assertOnlyBody(Comment $comment, string $body): void
    {
        $this->assertSame($body, $comment->body);
        $this->assertSame($this->user->id, (int) $comment->user_id);

        foreach (['guest_name', 'guest_email', 'ip', 'user_agent', 'import_source', 'import_id'] as $column) {
            $this->assertNull($comment->getAttribute($column), "{$column} was written from the browser.");
        }
    }

    public function test_the_thread_name_cannot_be_changed_from_the_browser(): void
    {
        $page = Livewire::test(Comments::class, ['model' => $this->article, 'thread' => 'support'])
            ->assertSet('thread', 'support');

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $page->set('thread', 'internal');
    }
}
