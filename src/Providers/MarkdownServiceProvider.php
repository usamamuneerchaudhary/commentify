<?php

namespace Usamamuneerchaudhary\Commentify\Providers;

use Illuminate\Support\ServiceProvider;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\DefaultAttributes\DefaultAttributesExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\TaskList\TaskListExtension;
use League\CommonMark\MarkdownConverter;
use Usamamuneerchaudhary\Commentify\Support\CommentLinks;

class MarkdownServiceProvider extends ServiceProvider
{
    /**
     * Register the CommonMark converter that renders comment bodies, strips raw HTML, marks links to other sites,
     * and stops at 20 levels of nesting.
     */
    public function register(): void
    {
        $this->app->singleton('markdown', function () {
            $environment = new Environment([
                'allow_unsafe_links' => false,
                'html_input' => 'strip',
                'max_nesting_level' => 20,
                'default_attributes' => [Link::class => ['rel' => CommentLinks::rel(...)]],
            ]);

            $environment->addExtension(new CommonMarkCoreExtension);
            $environment->addExtension(new StrikethroughExtension);
            $environment->addExtension(new AutolinkExtension);
            $environment->addExtension(new TaskListExtension);
            $environment->addEventListener(DocumentParsedEvent::class, CommentLinks::replaceImages(...), 10);
            $environment->addExtension(new DefaultAttributesExtension);

            return new MarkdownConverter($environment);
        });
    }

    /**
     * Markdown is configured during registration, so there is nothing to boot.
     */
    public function boot(): void
    {
        //
    }
}
