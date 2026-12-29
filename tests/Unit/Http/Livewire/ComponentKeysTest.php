<?php

use Livewire\Livewire;
use Usamamuneerchaudhary\Commentify\Http\Livewire\Comments;

class ComponentKeysTest extends TestCase
{
    use InteractsWithComments;

    public function test_child_components_have_text_keys(): void
    {
        foreach (['tailwind', 'bootstrap'] as $framework) {
            view()->getFinder()->replaceNamespace('commentify', [
                __DIR__."/../../../../resources/views/{$framework}",
                __DIR__.'/../../../../resources/views/shared',
            ]);
            $comment = $this->comment();

            $children = array_keys(Livewire::test(Comments::class, ['model' => $this->article])->snapshot['memo']['children']);

            $this->assertContains('comment-'.$comment->id, $children);
            $this->assertSame([], array_filter($children, 'is_int'));
        }
    }
}
