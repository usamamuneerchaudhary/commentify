<?php

namespace Usamamuneerchaudhary\Commentify\Support;

use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;

/**
 * What happens to links and images that people write in a comment.
 */
final class CommentLinks
{
    /**
     * The rel for a link, or null for one that stays on this site or when commentify.link_rel is empty.
     */
    public static function rel(Link $link): ?string
    {
        return self::isInternal($link->getUrl()) ? null : (config('commentify.link_rel', 'nofollow ugc noopener') ?: null);
    }

    /**
     * Show each image as a link to it when commentify.allow_images is off.
     */
    public static function replaceImages(DocumentParsedEvent $event): void
    {
        if (config('commentify.allow_images', true)) {
            return;
        }

        $images = [];

        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof Image) {
                $images[] = $node;
            }
        }

        foreach ($images as $image) {
            if (self::isInsideLink($image)) {
                $image->replaceWith($image->firstChild() ?? new Text);

                continue;
            }

            $link = new Link($image->getUrl(), $image->firstChild() === null ? $image->getUrl() : null);

            foreach ([...$image->children()] as $child) {
                $link->appendChild($child);
            }

            $image->replaceWith($link);
        }
    }

    /**
     * Whether an address stays on this site.
     */
    private static function isInternal(string $url): bool
    {
        if (preg_match('~^(?:[#?]|/(?!/))~', $url) === 1) {
            return true;
        }

        $host = parse_url($url, PHP_URL_HOST);
        $ownHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($host) && is_string($ownHost) && strcasecmp($host, $ownHost) === 0;
    }

    /**
     * Whether the node already sits inside a link, where a second link is not allowed.
     */
    private static function isInsideLink(Node $node): bool
    {
        while (($node = $node->parent()) !== null) {
            if ($node instanceof Link) {
                return true;
            }
        }

        return false;
    }
}
