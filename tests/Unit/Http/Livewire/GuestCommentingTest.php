<?php

use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comment as LivewireComment;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comments;
use Usamamuneerchaudhary\Commentify\Models\Comment;
use Usamamuneerchaudhary\Commentify\Models\User;

class GuestCommentingTest extends TestCase
{
    public function test_guest_can_post_comment_when_allowed(): void
    {
        config(['commentify.allow_guests' => true]);

        $article = ArticleStub::create([
            'slug' => Str::slug('Guest Article'),
        ]);

        Livewire::test(Comments::class, ['model' => $article])
            ->assertSee('Your name')
            ->assertSee('you@example.com')
            ->set('guest_name', 'Jane Guest')
            ->set('guest_email', 'jane@example.com')
            ->set('newCommentState.body', 'Hello from a guest!')
            ->call('postComment')
            ->assertSee('Hello from a guest!');

        $comment = Comment::query()->where('body', 'Hello from a guest!')->first();

        $this->assertNotNull($comment);
        $this->assertNull($comment->user_id);
        $this->assertSame('Jane Guest', $comment->guest_name);
        $this->assertSame('jane@example.com', $comment->guest_email);
        $this->assertTrue($comment->isGuest());
    }

    public function test_guest_cannot_post_when_disabled(): void
    {
        config(['commentify.allow_guests' => false]);

        $article = ArticleStub::create([
            'slug' => Str::slug('No Guest Article'),
        ]);

        Livewire::test(Comments::class, ['model' => $article])
            ->assertSee('Log in to comment!')
            ->assertDontSee('Your name');
    }

    public function test_guest_comment_uses_gravatar(): void
    {
        config(['commentify.allow_guests' => true]);

        $comment = Comment::query()->create([
            'body' => 'Guest avatar test',
            'guest_name' => 'Guest User',
            'guest_email' => 'guest@example.com',
            'commentable_type' => '\ArticleStub',
            'commentable_id' => 1,
            'is_approved' => true,
        ]);

        $expectedHash = md5('guest@example.com');

        $this->assertStringContainsString($expectedHash, $comment->authorAvatar());
    }

    public function test_guest_can_omit_email_when_not_required(): void
    {
        config([
            'commentify.allow_guests' => true,
            'commentify.guest.require_email' => false,
        ]);

        $article = ArticleStub::create([
            'slug' => Str::slug('Optional Email Article'),
        ]);

        Livewire::test(Comments::class, ['model' => $article])
            ->set('guest_name', 'Nameless Guest')
            ->set('newCommentState.body', 'No email from me')
            ->call('postComment')
            ->assertSee('No email from me');

        $comment = Comment::query()->where('body', 'No email from me')->first();

        $this->assertNotNull($comment);
        $this->assertSame('Nameless Guest', $comment->guest_name);
        $this->assertNull($comment->guest_email);
    }

    public function test_a_guest_comment_is_marked_as_one(): void
    {
        $user = User::factory()->create(['name' => 'Usama']);
        $article = ArticleStub::create(['slug' => 'guest-badge']);
        $guest = $article->comments()->create(['body' => 'Not me', 'guest_name' => 'Usama', 'is_approved' => true]);
        $member = $article->comments()->create(['body' => 'Me', 'user_id' => $user->id, 'is_approved' => true]);

        Livewire::test(LivewireComment::class, ['comment' => $guest])
            ->assertSeeText(__('commentify::commentify.comments.badge_guest'));
        Livewire::test(LivewireComment::class, ['comment' => $member])
            ->assertDontSeeText(__('commentify::commentify.comments.badge_guest'));
    }

    #[DataProvider('frameworks')]
    public function test_the_emoji_picker_script_is_pinned_and_waits_for_a_click(string $framework): void
    {
        View::prependNamespace('commentify', __DIR__."/../../../../resources/views/{$framework}");

        $html = Livewire::actingAs(User::factory()->create())
            ->test(Comments::class, ['model' => ArticleStub::create(['slug' => 'emoji'])])
            ->html();

        $this->assertMatchesRegularExpression('~npm/emoji-picker-element@\d+\.\d+\.\d+/index\.js~', $html);
        preg_match('/x-init="([^"]*autoGrow[^"]*)"/', $html, $init);
        $this->assertStringNotContainsString('ensureEmojiPickerLoaded', $init[1]);
    }

    public static function frameworks(): array
    {
        return ['tailwind' => ['tailwind'], 'bootstrap' => ['bootstrap']];
    }
}
