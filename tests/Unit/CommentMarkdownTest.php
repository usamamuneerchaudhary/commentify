<?php

use Usamamuneerchaudhary\Commentify\Models\Presenters\CommentPresenter;

class CommentMarkdownTest extends TestCase
{
    public function test_links_to_other_sites_carry_a_rel(): void
    {
        config(['app.url' => 'https://blog.test']);

        $html = CommentPresenter::preview('[out](https://example.com) https://example.org [in](https://blog.test/about) [path](/about)');

        $this->assertStringContainsString('<a rel="nofollow ugc noopener" href="https://example.com">out</a>', $html);
        $this->assertStringContainsString('<a rel="nofollow ugc noopener" href="https://example.org">', $html);
        $this->assertStringContainsString('<a href="https://blog.test/about">in</a>', $html);
        $this->assertStringContainsString('<a href="/about">path</a>', $html);
    }

    public function test_an_address_without_a_scheme_counts_as_another_site(): void
    {
        config(['app.url' => 'https://blog.test']);

        $this->assertStringContainsString('rel="nofollow ugc noopener"', CommentPresenter::preview('[out](//example.com/page)'));
    }

    public function test_the_rel_can_be_turned_off(): void
    {
        config(['commentify.link_rel' => null]);

        $this->assertStringContainsString('<a href="https://example.com">out</a>', CommentPresenter::preview('[out](https://example.com)'));
    }

    public function test_images_can_be_shown_as_links(): void
    {
        $body = '![a cat](https://example.com/cat.png)';
        $this->assertStringContainsString('<img', CommentPresenter::preview($body));

        config(['commentify.allow_images' => false]);

        $html = CommentPresenter::preview($body.' ![x](javascript:alert(1))');
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('rel="nofollow ugc noopener" href="https://example.com/cat.png">a cat</a>', $html);
    }

    public function test_deep_nesting_stops_at_a_limit(): void
    {
        $html = CommentPresenter::preview(str_repeat('>', 5000).' deep');

        $this->assertStringContainsString('deep', $html);
        $this->assertLessThanOrEqual(20, substr_count($html, '<blockquote>'));
        $this->assertSame(5, substr_count(CommentPresenter::preview('>>>>> fine'), '<blockquote>'));
    }
}
