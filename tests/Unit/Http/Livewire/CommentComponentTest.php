<?php

use Illuminate\Contracts\View\View;
use Livewire\Livewire;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comments;
use Usamamuneerchaudhary\Commentify\Models\Comment;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comment as LivewireComment;
use Usamamuneerchaudhary\Commentify\Models\User;

class CommentComponentTest extends TestCase
{

    public $article;
    public $episode;
    public $comment;

    public function setUp(): void
    {
        parent::setUp();

        $this->article = \ArticleStub::create([
            'slug' => \Illuminate\Support\Str::slug('Article One')
        ]);
        $this->episode = \EpisodeStub::create([
            'slug' => \Illuminate\Support\Str::slug('Episode One')
        ]);
        $this->user = User::factory()->create([
            'comment_banned_until' => null,
        ]);

        $this->comment = $this->article->comments()->create([
            'body' => 'This is a test comment!',
            'commentable_type' => '\ArticleStub',
            'commentable_id' => $this->article->id,
            'user_id' => $this->user->id,
            'parent_id' => null,
            'created_at' => now()
        ]);
    }

    public function test_it_can_edit_a_comment(): void
    {
        $this->actingAs($this->user);
        Livewire::test(\Usamamuneerchaudhary\Commentify\Http\Livewire\Comments::class, [
            'model' => $this->article
        ])
            ->set('newCommentState.body', $this->comment->body)
            ->call('postComment')
            ->assertSee($this->comment->body);

        Livewire::test(LivewireComment::class, [
            'comment' => $this->comment
        ])
            ->set('editState.body', 'Updated comment!!!')
            ->call('editComment')
            ->assertSee('Updated comment!!!');
    }

    public function test_only_authenticated_user_can_edit_a_comment(): void
    {
        Livewire::test(LivewireComment::class, [
            'comment' => $this->comment
        ])
            ->assertSee($this->comment->body)
            ->assertDontSee('Reply');
    }

    public function test_it_can_reply_to_a_comment(): void
    {
        $this->actingAs($this->user);
        $reply = $this->comment->children()->make([
            'body' => 'this is a reply',
            'parent_id' => $this->comment->id,
            'created_at' => now(),
            'updated_at' => now()
        ]);
        $reply->user()->associate($this->user);
        $reply->commentable()->associate($this->comment->commentable);
        $reply->save();

        Livewire::test(LivewireComment::class, [
            'comment' => $reply
        ])
            ->set('replyState.body', $reply)
            ->call('postReply')
            ->assertSee($reply->body);
    }

    public function test_it_can_only_edit_to_a_comment_if_owner(): void
    {
        $this->actingAs($this->user);

        if ($this->user->id == $this->comment->user_id) {
            Livewire::test(LivewireComment::class, [
                'comment' => $this->comment
            ])
                ->set('editState.body', 'Updated comment!!!')
                ->call('editComment')
                ->assertSee('Updated comment!!!');
        }
    }

    public function test_it_can_not_edit_a_comment_if_owned_by_another_user(): void
    {
        $newUser = User::factory()->create();
        $this->actingAs($newUser);

        if ($newUser->id != $this->comment->user_id) {
            Livewire::test(LivewireComment::class, [
                'comment' => $this->comment
            ])
                ->set('editState.body', 'Updated comment!!!')
                ->call('editComment')
                ->assertUnauthorized();
        }
    }

    public function test_it_can_only_delete_a_comment_if_owner(): void
    {
        $this->actingAs($this->user);

        if ($this->user->id == $this->comment->user_id) {
            Livewire::test(LivewireComment::class, [
                'comment' => $this->comment
            ])
                ->call('deleteComment')
                ->dispatch('refresh')
                ->set('showOptions', false);
            $this->assertTrue($this->comment->delete());
            $this->assertDatabaseHas('comments', []);
        }
    }

    public function test_only_authorized_users_can_edit_comments(): void
    {
        $user = User::factory()->create();
        $comment = Comment::factory()->create([
            'user_id' => $user->id
        ]);
        $this->actingAs(User::factory()->create());
        Livewire::test(LivewireComment::class, ['comment' => $comment])
            ->set('isEditing', true)
            ->set('editState.body', 'edited commented')
            ->call('editComment')
            ->assertStatus(401);
    }

    public function test_only_authorized_users_can_delete_comments(): void
    {
        $user = User::factory()->create();
        $comment = Comment::factory()->create([
            'user_id' => $user->id
        ]);

        $this->actingAs(User::factory()->create());
        Livewire::test(LivewireComment::class, ['comment' => $comment])
            ->call('deleteComment')
            ->assertStatus(401);
    }

    public function test_it_can_show_reply_boxes_for_child_comments(): void
    {
        $this->actingAs($this->user);
        $childComment = Comment::factory()->create([
            'parent_id' => $this->comment->id
        ]);

        Livewire::test(LivewireComment::class, ['comment' => $childComment])
            ->set('isReplying', true)
            ->assertSee('Post Reply')
            ->assertDontSee('Cancel');
    }

    public function test_it_can_mention_users_in_reply(): void
    {
        $this->actingAs($this->user);
        $user = User::factory()->create([
            'name' => 'Usama Munir'
        ]);
        $childComment = Comment::factory()->create([
            'parent_id' => $this->comment->id
        ]);

        $component = Livewire::test(LivewireComment::class, ['comment' => $childComment])
            ->set('isReplying', true)
            ->assertDontSee('@Usama_Munir')
            ->assertDontSee('@usamamunir')
            ->set('replyState.body', '@usama')
            ->call('getUsers', 'usama')
            ->assertSee('Usama')
            ->call('selectUser', 'usama');
        $this->assertEquals('@usama ', $component->get('replyState.body'));
    }

    public function test_it_can_mention_users_when_editing_a_child_comment(): void
    {
        $this->actingAs($this->user);
        $user = User::factory()->create([
            'name' => 'Usama Munir'
        ]);
        $childComment = Comment::factory()->create([
            'parent_id' => $this->comment->id,
            'user_id' => $this->user->id,
        ]);

        $component = Livewire::test(LivewireComment::class, ['comment' => $childComment])
            ->set('isEditing', true)
            ->assertDontSee('@Usama_Munir')
            ->assertDontSee('@usamamunir')
            ->set('editState.body', '@usama')
            ->call('getUsers', 'usama')
            ->assertSee('Usama')
            ->call('selectUser', 'usama');
        $this->assertEquals('@usama ', $component->get('editState.body'));
    }

    public function test_it_can_mention_users_when_editing_a_comment(): void
    {
        $this->actingAs($this->user);
        $user = User::factory()->create([
            'name' => 'Usama Munir'
        ]);


        $component = Livewire::test(LivewireComment::class, ['comment' => $this->comment])
            ->set('isEditing', true)
            ->assertDontSee('@Usama_Munir')
            ->assertDontSee('@usamamunir')
            ->set('editState.body', '@usama')
            ->call('getUsers', 'usama')
            ->assertSee('Usama')
            ->call('selectUser', 'usama');
        $this->assertEquals('@usama ', $component->get('editState.body'));
    }

    public function test_it_can_edit_comment(): void
    {
        $this->actingAs($this->user);
        Livewire::test(LivewireComment::class, ['comment' => $this->comment])
            ->set('isEditing', true)
            ->set('editState.body', 'This is an edited comment!!!!')
            ->call('editComment')
            ->assertSee('This is an edited comment!!!!');
    }

    public function test_it_can_delete_comment(): void
    {
        $this->actingAs($this->user);
        $this->assertNotNull($this->comment);
        Livewire::test(LivewireComment::class, ['comment' => $this->comment])
            ->call('deleteComment')
            ->dispatch('refresh')
            ->set('showOptions', false);
        $this->assertTrue($this->comment->delete());
        $this->assertDatabaseHas('comments', []);
    }

    public function test_it_shows_validation_error_on_edit_submit_if_required_fields_empty(): void
    {
        $this->actingAs($this->user);
        Livewire::test(LivewireComment::class, ['comment' => $this->comment])
            ->set('isEditing', true)
            ->set('editState.body', '')
            ->call('editComment')
            ->assertHasErrors(['editState.body' => 'required']);
    }

    public function test_it_shows_validation_error_on_reply_post_if_body_empty(): void
    {
        $user = User::factory()->create([
            'comment_banned_until' => null,
        ]);
        $this->actingAs($user);
        Livewire::test(LivewireComment::class, ['comment' => $this->comment])
            ->set('isReplying', true)
            ->set('replyState.body', '')
            ->call('postReply')
            ->assertHasErrors(['replyState.body' => 'required']);
    }

    public function test_it_renders_livewire_component_correctly(): void
    {
        $this->actingAs($this->user);

        $view = Livewire::test(LivewireComment::class, ['comment' => $this->comment])
            ->assertViewIs('commentify::livewire.comment')
            ->assertSeeHtml('id="comment-'.$this->comment->id.'"')
            ->assertViewHas('comment');
    }

    public function test_can_search_for_users_for_mentioning(): void
    {
        $this->actingAs($this->user);
        $user1 = User::factory()->create([
            'name' => 'Usama Munir'
        ]);
        $user2 = User::factory()->create([
            'name' => 'John Doe'
        ]);
        Livewire::test(LivewireComment::class, ['comment' => $this->comment])
            ->set('isEditing', true)
            ->call('getUsers', 'usa')
            ->assertSee($user1->name);
    }

    public function test_it_should_not_set_edit_state_if_not_editing(): void
    {
        $this->actingAs($this->user);

        Livewire::test(LivewireComment::class, ['comment' => $this->comment])
            ->set('isEditing', false);

        $this->assertNotEquals([
            'body' => $this->comment->body
        ], $this->comment->editState);
    }

    public function test_it_should_not_set_reply_state_if_not_replying(): void
    {
        $this->actingAs($this->user);

        Livewire::test(LivewireComment::class, ['comment' => $this->comment])
            ->set('isReplying', false);

        $this->assertNotEquals([
            'body' => $this->comment->body
        ], $this->comment->replyState);
    }

    public function test_it_should_only_post_reply_if_parent_comment(): void
    {
        $this->actingAs($this->user);
        $reply = $this->comment->children()->make([
            'body' => 'this is a reply',
            'parent_id' => $this->comment->id,
            'created_at' => now(),
            'updated_at' => now()
        ]);
        $reply->user()->associate($this->user);
        $reply->commentable()->associate($this->comment->commentable);
        $reply->save();

        Livewire::test(LivewireComment::class, [
            'comment' => $reply
        ])
            ->set('isReplying', true)
            ->set('replyState.body', $reply)
            ->call('postReply')
            ->assertSee($reply->body);

        $this->assertCount(1, $this->comment->children);
        $this->assertEquals('this is a reply', $this->comment->children->first()->body);
    }

}
