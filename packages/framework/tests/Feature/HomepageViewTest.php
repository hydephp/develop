<?php

declare(strict_types=1);

namespace Hyde\Framework\Testing\Feature;

use Hyde\Hyde;
use Hyde\Facades\Filesystem;
use Hyde\Pages\BladePage;
use Hyde\Testing\TestCase;
use Hyde\Pages\MarkdownPost;
use Hyde\Testing\TestsBladeViews;

/**
 * Test to ensure all homepages can be rendered.
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
class HomepageViewTest extends TestCase
{
    use TestsBladeViews;

    public function testBlankHomepage()
    {
        Hyde::shareViewData(new BladePage('index'));

        $view = $this->view(view('hyde::homepages.blank'));

        $view->assertSee('HydePHP')
            ->assertSee('Hello World!');
    }

    public function testWelcomeHomepage()
    {
        Hyde::shareViewData(new BladePage('index'));

        $view = $this->view(view('hyde::homepages.welcome'));

        $view->assertSee('HydePHP')
            ->assertSee('Welcome to HydePHP!');
    }

    public function testWelcomeHomepageWithFavicon()
    {
        if (Filesystem::missing('_media/favicon.ico')) {
            $this->file('_media/favicon.ico');
        }

        config(['hyde.url' => null, 'hyde.cache_busting' => false]);
        Hyde::shareViewData(new BladePage('index'));

        $this->view(view('hyde::homepages.welcome'))
            ->assertSeeHtml('<link rel="icon" href="media/favicon.ico" type="image/x-icon">');
    }

    public function testWelcomeHomepageWithoutFavicon()
    {
        $path = Hyde::path('_media/favicon.ico');
        $contents = Filesystem::exists($path) ? Filesystem::get($path) : null;

        try {
            Filesystem::unlinkIfExists($path);
            Hyde::shareViewData(new BladePage('index'));

            $this->view(view('hyde::homepages.welcome'))
                ->assertSee('Welcome to HydePHP!')
                ->assertDontSee('<link rel="icon"', false);
        } finally {
            if ($contents !== null) {
                Filesystem::put($path, $contents);
            }
        }
    }

    public function testPostFeedHomepage()
    {
        Hyde::shareViewData(new BladePage('index'));

        $view = $this->view(view('hyde::homepages.post-feed'));

        $view->assertSee('HydePHP')
            ->assertSee('Latest Posts')
            ->assertSeeHtml('id="post-feed"');
    }

    public function testPostFeedHomepageWithPosts()
    {
        Hyde::shareViewData(new BladePage('index'));

        Hyde::pages()->add(new MarkdownPost('hello-world', ['author' => 'mr_hyde'], 'Hello World!'));

        $view = $this->view(view('hyde::homepages.post-feed'));

        $view->assertSee('HydePHP')
            ->assertSee('Latest Posts')
            ->assertSeeHtml('id="post-feed"')
            ->assertSeeHtml('<a href="posts/hello-world.html"')
            ->assertSee('Hello World!')
            ->assertSee('Mr. Hyde');
    }
}
