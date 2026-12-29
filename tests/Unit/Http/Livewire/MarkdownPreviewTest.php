<?php

use Livewire\Livewire;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comment as LivewireComment;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comments;
use Usamamuneerchaudhary\Commentify\Models\User;

class MarkdownPreviewTest extends TestCase
{
    use InteractsWithComments;

    public function test_a_writer_sees_a_preview(): void
    {
        $this->actingAs($this->user);

        $this->assertStringContainsString('<strong>Hello</strong>', $this->preview('**Hello**'));
    }

    public function test_a_guest_sees_a_preview_when_guests_may_comment(): void
    {
        config(['commentify.allow_guests' => true]);

        $this->assertStringContainsString('<strong>Hello</strong>', $this->preview('**Hello**'));
    }

    public function test_a_visitor_who_may_not_comment_gets_no_preview(): void
    {
        User::factory()->create(['name' => 'Jane Doe']);

        $this->assertSame('', $this->preview('@jane_doe'));
        $comment = Livewire::test(LivewireComment::class, ['comment' => $this->comment()])->call('previewMarkdown', '@jane_doe');
        $this->assertSame('', $comment->effects['returns'][0]);
    }

    public function test_there_is_no_preview_when_it_is_turned_off(): void
    {
        config(['commentify.enable_markdown_preview' => false]);
        $this->actingAs($this->user);

        $this->assertSame('', $this->preview('**Hello**'));
    }

    public function test_a_preview_follows_the_length_limit(): void
    {
        config(['commentify.max_length' => 20]);
        $this->actingAs($this->user);

        $this->assertStringContainsString(str_repeat('é', 20), $this->preview(str_repeat('é', 20)));
        $tooLong = $this->preview(str_repeat('é', 21));
        $this->assertStringNotContainsString('é', $tooLong);
        $this->assertStringContainsString('20', $tooLong);
    }

    public function test_previews_have_a_rate_limit_of_their_own(): void
    {
        config(['commentify.rate_limit.previews' => 2]);
        $this->actingAs($this->user);

        $this->preview('One');
        $this->assertStringContainsString('Two', $this->preview('Two'));
        $this->assertStringNotContainsString('Three', $this->preview('Three'));

        $this->travel(61)->seconds();
        $this->assertStringContainsString('Four', $this->preview('Four'));
    }

    public function test_previews_are_not_limited_when_the_rate_limit_is_off(): void
    {
        config(['commentify.rate_limit.previews' => 1, 'commentify.rate_limit.enabled' => false]);
        $this->actingAs($this->user);

        $this->preview('One');
        $this->assertStringContainsString('Two', $this->preview('Two'));
    }

    private function preview(string $body): string
    {
        return Livewire::test(Comments::class, ['model' => $this->article])
            ->call('previewMarkdown', $body)
            ->effects['returns'][0];
    }
}
