<?php

use Livewire\Livewire;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comment as LivewireComment;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comments;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Like;
use Usamamuneerchaudhary\Commentify\Models\Comment;
use Usamamuneerchaudhary\Commentify\Models\User;

class ReadOnlyThreadComment extends LivewireComment
{
    public function commentSetting(string $key, mixed $default = null): mixed
    {
        return $key === 'read_only' ? true : parent::commentSetting($key, $default);
    }
}

class PostingLimitsTest extends TestCase
{
    use InteractsWithComments;

    public function test_comments_and_replies_share_one_rate_limit(): void
    {
        config(['commentify.rate_limit.max_attempts' => 2]);
        $comment = $this->comment();

        $page = Livewire::actingAs($this->user)->test(Comments::class, ['model' => $this->article])
            ->set('newCommentState.body', 'One')->call('postComment')->assertHasNoErrors();
        Livewire::actingAs($this->user)->test(LivewireComment::class, ['comment' => $comment])
            ->set('replyState.body', 'Two')->call('postReply')->assertHasNoErrors();
        $page->set('newCommentState.body', 'Three')->call('postComment')
            ->assertHasErrors('newCommentState.body')
            ->assertSet('newCommentState.body', 'Three');
        Livewire::actingAs($this->user)->test(LivewireComment::class, ['comment' => $comment])
            ->set('isReplying', true)->set('replyState.body', 'Four')->call('postReply')->assertHasErrors('replyState.body');

        $this->assertSame(3, Comment::count());

        $this->travel(61)->seconds();
        $page->call('postComment')->assertHasNoErrors();
        $this->assertSame(4, Comment::count());
    }

    public function test_a_failed_try_does_not_use_up_the_limit(): void
    {
        config(['commentify.rate_limit.max_attempts' => 1]);

        Livewire::actingAs($this->user)->test(Comments::class, ['model' => $this->article])
            ->call('postComment')->assertHasErrors(['newCommentState.body' => 'required'])
            ->set('newCommentState.body', 'Now with words')->call('postComment')->assertHasNoErrors();
    }

    public function test_the_rate_limit_can_be_turned_off(): void
    {
        config(['commentify.rate_limit.enabled' => false, 'commentify.rate_limit.max_attempts' => 1]);
        $page = Livewire::actingAs($this->user)->test(Comments::class, ['model' => $this->article]);

        foreach (['One', 'Two', 'Three'] as $body) {
            $page->set('newCommentState.body', $body)->call('postComment')->assertHasNoErrors();
        }
    }

    public function test_a_filled_honeypot_is_dropped_without_a_word(): void
    {
        $comment = $this->comment();

        Livewire::actingAs($this->user)->test(Comments::class, ['model' => $this->article])
            ->assertSeeHtml('wire:model="commentifyTrap"')
            ->set('newCommentState.body', 'Buy pills')->set('commentifyTrap', 'https://spam.test')
            ->call('postComment')->assertHasNoErrors()->assertSet('newCommentState.body', '');
        Livewire::actingAs($this->user)->test(LivewireComment::class, ['comment' => $comment])
            ->set('replyState.body', 'Buy pills')->set('commentifyTrap', 'https://spam.test')
            ->call('postReply')->assertHasNoErrors();

        $this->assertSame(1, Comment::count());
    }

    public function test_the_honeypot_can_be_turned_off(): void
    {
        config(['commentify.honeypot' => false]);

        Livewire::actingAs($this->user)->test(Comments::class, ['model' => $this->article])
            ->assertDontSeeHtml('commentifyTrap"')
            ->set('newCommentState.body', 'Hello')->set('commentifyTrap', 'x')->call('postComment');

        $this->assertSame(1, Comment::count());
    }

    public function test_long_comments_replies_and_edits_are_refused(): void
    {
        config(['commentify.max_length' => 20]);
        $comment = $this->comment();
        $long = str_repeat('é', 21);

        Livewire::actingAs($this->user)->test(Comments::class, ['model' => $this->article])
            ->set('newCommentState.body', $long)->call('postComment')->assertHasErrors(['newCommentState.body' => 'max'])
            ->set('newCommentState.body', str_repeat('é', 20))->call('postComment')->assertHasNoErrors();
        Livewire::actingAs($this->user)->test(LivewireComment::class, ['comment' => $comment])
            ->set('replyState.body', $long)->call('postReply')->assertHasErrors(['replyState.body' => 'max'])
            ->set('editState.body', $long)->call('editComment')->assertHasErrors(['editState.body' => 'max']);
    }

    public function test_one_address_can_only_leave_a_few_guest_likes_on_a_comment(): void
    {
        config(['commentify.guest_likes_per_ip' => 3]);
        $comment = $this->comment();
        $this->guestLikes($comment, 2);

        $button = Livewire::test(Like::class, ['comment' => $comment->fresh()])->call('like')->assertSet('count', 3);
        $this->assertSame(3, $comment->likes()->count());

        $button->call('like')->assertSet('count', 2);
        $this->guestLikes($comment, 1);
        $button->call('like')->assertSet('count', 2);
        $this->assertSame(3, $comment->likes()->count());

        Livewire::actingAs($this->user)->test(Like::class, ['comment' => $comment->fresh()])->call('like')->assertSet('count', 4);
    }

    public function test_a_signed_in_user_without_a_number_as_id_is_not_counted_as_a_guest(): void
    {
        config(['commentify.guest_likes_per_ip' => 1]);
        $comment = $this->comment();
        $this->guestLikes($comment, 1);
        $user = (new User)->setKeyType('string')->forceFill(['id' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d']);

        Livewire::actingAs($user)->test(Like::class, ['comment' => $comment->fresh()])->call('like')->assertSet('count', 2);
    }

    public function test_the_limit_on_guest_likes_can_be_turned_off(): void
    {
        config(['commentify.guest_likes_per_ip' => 0]);
        $comment = $this->comment();
        $this->guestLikes($comment, 10);

        Livewire::test(Like::class, ['comment' => $comment->fresh()])->call('like')->assertSet('count', 11);
    }

    public function test_likes_have_a_rate_limit_of_their_own(): void
    {
        config(['commentify.rate_limit.likes' => 2]);
        $comment = $this->comment();

        $button = Livewire::actingAs($this->user)->test(Like::class, ['comment' => $comment])
            ->call('like')->call('like')->assertSet('count', 0)
            ->call('like')->assertSet('count', 0);

        $this->travel(61)->seconds();
        $button->call('like')->assertSet('count', 1);
    }

    public function test_a_reply_follows_the_settings_of_its_thread(): void
    {
        $comment = $this->comment();

        Livewire::actingAs($this->user)->test(ReadOnlyThreadComment::class, ['comment' => $comment])
            ->set('replyState.body', 'Too late')->call('postReply');

        $this->assertSame(1, Comment::count());
    }

    private function guestLikes(Comment $comment, int $count): void
    {
        foreach (range(1, $count) as $number) {
            $comment->likes()->create(['ip' => '127.0.0.1', 'user_agent' => "Browser {$number}"]);
        }
    }
}
