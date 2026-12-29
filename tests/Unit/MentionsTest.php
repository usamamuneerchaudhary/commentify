<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Usamamuneerchaudhary\Commentify\Commentify;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comments;
use Usamamuneerchaudhary\Commentify\Models\Presenters\CommentPresenter;
use Usamamuneerchaudhary\Commentify\Models\User;
use Usamamuneerchaudhary\Commentify\Support\MentionSearch;

class MentionsTest extends TestCase
{
    use InteractsWithComments;

    private function useHandles(): void
    {
        Schema::table('users', fn ($table) => $table->string('username')->nullable());
        config(['commentify.mentions.handle_column' => 'username', 'commentify.users_route_key' => 'username']);
    }

    public function test_a_name_picked_from_the_list_becomes_a_link(): void
    {
        config(['commentify.users_route_key' => 'id']);
        $user = User::factory()->create(['name' => 'Usama Muneer']);

        $body = Livewire::actingAs($this->user)->test(Comments::class, ['model' => $this->article])
            ->set('newCommentState.body', 'Thanks @usa')
            ->call('selectUser', 'Usama Muneer')
            ->get('newCommentState.body');

        $this->assertStringContainsString('<a href="/users/'.$user->id.'">@usama_muneer</a>', CommentPresenter::preview($body));
    }

    public function test_a_handle_column_is_used_for_the_list_and_the_link(): void
    {
        $this->useHandles();
        User::factory()->create(['name' => 'Usama Muneer', 'username' => 'usama-1']);

        $page = Livewire::actingAs($this->user)->test(Comments::class, ['model' => $this->article])
            ->set('newCommentState.body', 'Thanks @usama-')
            ->call('getUsers', 'usama-')
            ->assertSee('Usama Muneer')
            ->call('selectUser', 'usama-1')
            ->assertSet('newCommentState.body', 'Thanks @usama-1 ');

        $this->assertStringContainsString('<a href="/users/usama-1">@usama-1</a>', CommentPresenter::preview($page->get('newCommentState.body')));
        $this->assertStringContainsString('<a href="/users/usama-1">@usama-1</a>.', CommentPresenter::preview('Ask @usama-1.'));
    }

    public function test_mentions_are_left_alone_in_addresses_code_and_emails(): void
    {
        User::factory()->create(['name' => 'usama']);

        $html = CommentPresenter::preview('[page](https://example.com/@usama) `@usama` hi@usama');

        $this->assertStringNotContainsString('/users/usama', $html);
        $this->assertStringContainsString('href="https://example.com/@usama"', $html);
    }

    public function test_many_mentions_take_one_query(): void
    {
        User::factory()->create(['name' => 'one']);
        User::factory()->create(['name' => 'two']);
        DB::enableQueryLog();

        CommentPresenter::preview('@one @two @three @one');

        $this->assertCount(1, DB::getQueryLog());
    }

    public function test_a_name_cannot_run_script_from_the_list(): void
    {
        foreach (['tailwind', 'bootstrap'] as $framework) {
            $html = view()->file(__DIR__."/../../resources/views/{$framework}/livewire/partials/dropdowns/users.blade.php", [
                'users' => User::factory()->count(1)->make(['id' => 9, 'name' => "x'),alert(1),('"]),
            ])->render();

            preg_match('/wire:click="([^"]*)"/', $html, $matches);
            $this->assertStringNotContainsString("'),alert(1)", html_entity_decode($matches[1], ENT_QUOTES));
        }
    }

    public function test_searching_for_people_needs_a_longer_term_and_an_account(): void
    {
        User::factory()->create(['name' => 'Usama Muneer']);

        Livewire::actingAs($this->user)->test(Comments::class, ['model' => $this->article])
            ->call('getUsers', 'u')->assertDontSee('Usama Muneer')
            ->call('getUsers', '%%')->assertDontSee('Usama Muneer');

        auth()->logout();
        $guest = Livewire::test(Comments::class, ['model' => $this->article])->call('getUsers', 'usama');
        $this->assertCount(0, $guest->get('users'));
    }

    public function test_searching_for_people_is_throttled(): void
    {
        config(['commentify.mentions.throttle_attempts' => 2]);
        User::factory()->create(['name' => 'Usama Muneer']);

        $page = Livewire::actingAs($this->user)->test(Comments::class, ['model' => $this->article])
            ->call('getUsers', 'usama')->call('getUsers', 'usama');
        $this->assertCount(1, $page->get('users'));

        $this->assertCount(0, $page->call('getUsers', 'usama')->get('users'));
    }

    public function test_a_comment_knows_who_it_mentions(): void
    {
        $this->useHandles();
        $one = User::factory()->create(['username' => 'one']);
        $two = User::factory()->create(['username' => 'two-2']);
        $comment = $this->comment(['body' => 'Hi @one, @two-2 and @nobody. `@one` hi@two-2 @one']);

        $this->assertSame([$one->id, $two->id], $comment->mentionedUsers()->modelKeys());
        $this->assertCount(0, $this->comment(['body' => 'Hi all'])->mentionedUsers());
    }

    public function test_an_app_can_limit_who_is_mentioned(): void
    {
        User::factory()->create(['name' => 'usama', 'email_verified_at' => null]);
        Commentify::limitMentionsUsing(fn ($users) => $users->whereNotNull('email_verified_at'));

        try {
            $this->assertCount(0, MentionSearch::defaultQuery('usama'));
            $this->assertStringNotContainsString('<a ', CommentPresenter::preview('Hi @usama'));
        } finally {
            Commentify::limitMentionsUsing(null);
        }

        $this->assertStringContainsString('<a ', CommentPresenter::preview('Hi @usama'));
    }
}
