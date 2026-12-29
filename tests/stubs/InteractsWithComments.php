<?php

use Illuminate\Support\Str;
use Usamamuneerchaudhary\Commentify\Models\Comment;
use Usamamuneerchaudhary\Commentify\Models\User;

trait InteractsWithComments
{
    protected ArticleStub $article;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->article = ArticleStub::create(['slug' => Str::slug('Article One')]);
        $this->user = User::factory()->create();
    }

    protected function comment(array $attributes = []): Comment
    {
        return $this->article->comments()->create([
            'body' => 'A comment',
            'user_id' => $this->user->id,
            'is_approved' => true,
            ...$attributes,
        ]);
    }

    protected function reply(Comment $parent, array $attributes = []): Comment
    {
        return $this->comment(['body' => 'A reply', 'parent_id' => $parent->id, ...$attributes]);
    }
}
