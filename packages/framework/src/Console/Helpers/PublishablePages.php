<?php

declare(strict_types=1);

namespace Hyde\Console\Helpers;

use Hyde\Pages\BladePage;

/**
 * The catalog of starter pages offered by the `publish --page` command.
 *
 * @internal This class is scoped to the publish command and should not be used elsewhere.
 */
final class PublishablePages
{
    /**
     * The destinations follow the configured Blade page source directory, so the catalog is built on each
     * call rather than cached.
     *
     * @return array<string, PublishablePage>
     */
    public static function all(): array
    {
        return collect([
            new PublishablePage(
                key: 'welcome',
                label: 'Welcome page',
                description: 'the default landing page',
                source: 'resources/views/homepages/welcome.blade.php',
                defaultTarget: BladePage::sourcePath('index'),
            ),
            new PublishablePage(
                key: 'posts',
                label: 'Posts feed',
                description: 'a feed of your latest posts',
                source: 'resources/views/homepages/post-feed.blade.php',
                defaultTarget: BladePage::sourcePath('posts'),
                alternativeTargets: [BladePage::sourcePath('index') => 'Use as your site homepage'],
            ),
            new PublishablePage(
                key: '404',
                label: '404 page',
                description: 'a custom not-found page',
                source: 'resources/views/pages/404.blade.php',
                defaultTarget: BladePage::sourcePath('404'),
            ),
        ])->keyBy(fn (PublishablePage $page): string => $page->key)->all();
    }
}
