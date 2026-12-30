<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Usamamuneerchaudhary\Commentify\Commentify;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comment as CommentComponent;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comments;
use Usamamuneerchaudhary\Commentify\Models\Comment;
use Usamamuneerchaudhary\Commentify\Models\Presenters\CommentPresenter;
use Usamamuneerchaudhary\Commentify\Models\User;
use Usamamuneerchaudhary\Commentify\Support\MentionSearch;

class CentralUser extends User
{
    protected $connection = 'central';
}

class MentionScopeTest extends TestCase
{
    use InteractsWithComments {
        setUp as setUpComments;
    }

    private User $commenter;

    private User $stranger;

    protected function setUp(): void
    {
        $this->setUpComments();

        $this->commenter = User::factory()->create(['name' => 'sam_here']);
        $this->stranger = User::factory()->create(['name' => 'sam_away']);
        $this->comment(['user_id' => $this->commenter->id]);
    }

    protected function tearDown(): void
    {
        Commentify::limitMentionsUsing(null);
        Model::preventLazyLoading(false);

        parent::tearDown();
    }

    /**
     * @return list<string>
     */
    private function found(Testable $component): array
    {
        return $component->call('getUsers', 'sam')->get('users')->pluck('name')->all();
    }

    private function thread(): Testable
    {
        return Livewire::test(Comments::class, ['model' => $this->article]);
    }

    public function test_everyone_is_found_by_default(): void
    {
        $this->actingAs($this->user);

        $this->assertSame(['sam_away', 'sam_here'], $this->found($this->thread()));
    }

    public function test_the_list_can_be_limited_to_commenters(): void
    {
        config(['commentify.mentions.scope' => 'commenters']);
        $this->actingAs($this->user);

        $this->assertSame(['sam_here'], $this->found($this->thread()));
        $this->assertSame(['sam_here'], $this->found(Livewire::test(CommentComponent::class, ['comment' => $this->comment()])));
    }

    public function test_commenters_of_another_page_are_not_found(): void
    {
        config(['commentify.mentions.scope' => 'commenters']);
        $other = ArticleStub::create(['slug' => 'other']);
        $sameId = EpisodeStub::create(['slug' => 'episode']);
        $this->assertSame($this->article->id, $sameId->id);

        foreach ([$other, $sameId] as $page) {
            $page->comments()->create(['body' => 'Hi', 'user_id' => $this->stranger->id, 'is_approved' => true]);
        }

        $this->assertSame(['sam_here'], MentionSearch::defaultQuery('sam', $this->article)->pluck('name')->all());
    }

    #[DataProvider('hiddenComments')]
    public function test_a_hidden_comment_does_not_make_someone_findable(array $attributes): void
    {
        config(['commentify.mentions.scope' => 'commenters']);
        $this->comment(['user_id' => $this->stranger->id, ...$attributes]);

        $this->assertSame(['sam_here'], MentionSearch::defaultQuery('sam', $this->article)->pluck('name')->all());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function hiddenComments(): array
    {
        return [
            'waiting' => [['is_approved' => false]],
            'deleted' => [['deleted_at' => '2026-01-01 00:00:00']],
        ];
    }

    public function test_guests_only_find_commenters(): void
    {
        config(['commentify.allow_guests' => true]);

        $this->assertSame(['sam_here'], $this->found($this->thread()));
    }

    public function test_a_limited_search_without_a_page_finds_nobody(): void
    {
        config(['commentify.mentions.scope' => 'commenters']);

        $this->assertCount(0, MentionSearch::defaultQuery('sam'));
        $this->assertStringNotContainsString('<a ', CommentPresenter::preview('Hi @sam_here'));
    }

    public function test_a_misspelled_scope_does_not_show_everyone(): void
    {
        config(['commentify.mentions.scope' => 'commentors']);

        $this->assertSame(['sam_here'], MentionSearch::defaultQuery('sam', $this->article)->pluck('name')->all());
    }

    public function test_links_and_mentioned_users_follow_the_scope(): void
    {
        config(['commentify.mentions.scope' => 'commenters']);
        $comment = $this->comment(['body' => 'Hi @sam_here and @sam_away']);

        $html = $comment->presenter()->replaceUserMentions($comment->presenter()->markdownBody());

        $this->assertStringContainsString('>@sam_here</a>', $html);
        $this->assertStringNotContainsString('>@sam_away</a>', $html);
        $this->assertSame(['sam_here'], $comment->mentionedUsers()->pluck('name')->all());
    }

    public function test_a_stored_guest_comment_only_mentions_commenters(): void
    {
        $body = 'Hi @sam_here and @sam_away';
        $byGuest = $this->comment(['body' => $body, 'user_id' => null, 'guest_name' => 'Visitor']);

        $this->actingAs($this->user);

        $this->assertSame(['sam_here'], $byGuest->mentionedUsers()->pluck('name')->all());
        $this->assertCount(2, $this->comment(['body' => $body])->mentionedUsers());
    }

    public function test_the_preview_does_not_tell_who_has_an_account(): void
    {
        config(['commentify.mentions.scope' => 'commenters']);
        $this->actingAs($this->user);

        foreach ([$this->thread(), Livewire::test(CommentComponent::class, ['comment' => $this->comment()])] as $component) {
            $html = $component->instance()->previewMarkdown('@sam_here @sam_away');

            $this->assertStringContainsString('>@sam_here</a>', $html);
            $this->assertStringNotContainsString('>@sam_away</a>', $html);
        }
    }

    public function test_the_preview_of_a_guest_only_links_commenters(): void
    {
        config(['commentify.allow_guests' => true]);

        $html = $this->thread()->instance()->previewMarkdown('@sam_here @sam_away');

        $this->assertStringContainsString('>@sam_here</a>', $html);
        $this->assertStringNotContainsString('>@sam_away</a>', $html);
    }

    public function test_an_app_can_limit_mentions_by_page(): void
    {
        $seen = [];
        Commentify::limitMentionsUsing(function (Builder $users, ?Model $page, ?string $thread) use (&$seen): void {
            $seen[] = [$page?->getKey(), $thread];
            $users->whereKey($this->stranger->id);
        });
        $this->actingAs($this->user);

        $this->assertSame(['sam_away'], $this->found($this->thread()));
        $this->assertSame(['sam_away'], $this->comment(['body' => '@sam_here @sam_away'])->mentionedUsers()->pluck('name')->all());
        $this->assertSame([[$this->article->id, 'default'], [$this->article->id, 'default']], $seen);
    }

    public function test_an_app_limit_cannot_widen_what_guests_find(): void
    {
        config(['commentify.allow_guests' => true]);
        Commentify::limitMentionsUsing(fn (Builder $users) => $users->whereNotNull('id')->orWhereNotNull('name'));

        $this->assertSame(['sam_here'], $this->found($this->thread()));
    }

    public function test_users_may_live_in_another_database(): void
    {
        config(['commentify.mentions.scope' => 'commenters', 'database.connections.central' => config('database.connections.testbench')]);
        config(['commentify.user_model' => CentralUser::class]);
        Schema::connection('central')->create('users', function ($table): void {
            $table->id();
            $table->string('name');
        });
        CentralUser::query()->insert([
            ['id' => $this->commenter->id, 'name' => 'sam_here'],
            ['id' => $this->stranger->id, 'name' => 'sam_away'],
        ]);

        $this->assertSame(['sam_here'], MentionSearch::defaultQuery('sam', $this->article)->pluck('name')->all());
    }

    public function test_the_thread_renders_while_lazy_loading_is_prevented(): void
    {
        config(['commentify.mentions.scope' => 'commenters']);
        $this->comment(['body' => 'One @sam_here']);
        $this->comment(['body' => 'Two @sam_here']);
        Model::preventLazyLoading();

        $comments = Comment::query()->with(['user', 'likes'])->get();

        foreach ($comments->where('body', '!=', 'A comment') as $comment) {
            $this->assertStringContainsString('>@sam_here</a>', $comment->presenter()->replaceUserMentions($comment->body));
        }
    }
}
