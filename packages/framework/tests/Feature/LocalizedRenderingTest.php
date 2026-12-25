<?php

declare(strict_types=1);

namespace Hyde\Framework\Testing\Feature;

use Hyde\Hyde;
use Hyde\Testing\TestCase;
use Hyde\Facades\Localization;
use Hyde\Testing\LocalizesSites;
use Hyde\Foundation\Facades\Routes;
use Hyde\Framework\Features\Navigation\MainNavigationMenu;
use Hyde\Framework\Features\Navigation\DocumentationSidebar;

/**
 * Tests what a localized site renders: that each language gets its own navigation, that the
 * languages of a page are linked to each other, and that the page declares its language.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\Hyde\Facades\Localization::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\Hyde\Pages\Concerns\HydePage::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\Hyde\Pages\MarkdownPost::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\Hyde\Framework\Features\XmlGenerators\RssFeedGenerator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\Hyde\Framework\Features\XmlGenerators\SitemapGenerator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\Hyde\Framework\Features\Navigation\NavigationMenuGenerator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\Hyde\Framework\Features\Navigation\DocumentationSidebar::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\Hyde\Framework\Features\Documentation\Versioning\DocumentationVersions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\Hyde\Framework\Features\Metadata\PageMetadataBag::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\Hyde\Markdown\Processing\DynamicMarkdownLinkProcessor::class)]
class LocalizedRenderingTest extends TestCase
{
    use LocalizesSites;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutDefaultPages();
        $this->withoutDocumentationSearch();
    }

    protected function tearDown(): void
    {
        $this->restoreDefaultPages();
        $this->restoreDocumentationSearch();

        parent::tearDown();
    }

    /** Render a route the way the static site builder and the realtime compiler both do. */
    protected function render(string $routeKey): string
    {
        return Hyde::renderPage(Routes::get($routeKey)->getPage());
    }

    public function testNavigationMenusOnlyListTheRoutesOfTheirOwnLanguage()
    {
        $this->source('_pages/about.md', 'About', 'Body.');
        $this->source('_pages/contact.md', 'Contact', 'Body.');

        $this->withLanguages();

        Localization::usingLanguage('de', function (): void {
            $this->assertSame(['de/about', 'de/contact'], $this->menuRouteKeys(MainNavigationMenu::get()));
        });

        Localization::usingLanguage('en', function (): void {
            $this->assertSame(['en/about', 'en/contact'], $this->menuRouteKeys(MainNavigationMenu::get()));
        });
    }

    public function testRenderedNavigationDoesNotLinkToAnotherLanguage()
    {
        $this->source('_pages/about.md', 'About', 'Body.');
        $this->source('_pages/contact.md', 'Contact', 'Body.');

        $this->withLanguages();

        $html = $this->render('de/about');

        $this->assertStringContainsString('de/contact.html', $html);
        $this->assertStringNotContainsString('en/contact.html', $html);
    }

    public function testThePageDeclaresTheLanguageItWasCompiledFor()
    {
        $this->source('_pages/about.md', 'About', 'Body.');

        $this->withLanguages();

        $this->assertStringContainsString('<html lang="de"', $this->render('de/about'));
        $this->assertStringContainsString('<html lang="en"', $this->render('en/about'));
    }

    public function testEachLanguageDeclaresItsOwnCanonicalUrl()
    {
        $this->source('_pages/about.md', 'About', 'Body.');

        $this->withSiteUrl();
        $this->withLanguages();

        $this->assertStringContainsString('rel="canonical" href="https://example.com/de/about.html"', $this->render('de/about'));
        $this->assertStringContainsString('rel="canonical" href="https://example.com/en/about.html"', $this->render('en/about'));
    }

    public function testThePageLinksToItsOtherLanguagesWithHreflang()
    {
        $this->source('_pages/about.md', 'About', 'Body.');

        $this->withSiteUrl();
        $this->withLanguages();

        $html = $this->render('de/about');

        $this->assertStringContainsString('<link rel="alternate" href="https://example.com/en/about.html" hreflang="en">', $html);
        $this->assertStringContainsString('<link rel="alternate" href="https://example.com/de/about.html" hreflang="de">', $html);

        // The x-default alternate points at the default-language version of this same
        // page, not the site webroot, which only redirects to the default language.
        $this->assertStringContainsString('<link rel="alternate" href="https://example.com/en/about.html" hreflang="x-default">', $html);
    }

    public function testTheLanguageSwitcherLinksToTheSamePageInTheOtherLanguage()
    {
        $this->source('_pages/about.md', 'About', 'Body.');

        $this->withLanguages();

        $html = $this->render('de/about');

        $this->assertStringContainsString('id="language-switcher"', $html);
        $this->assertStringContainsString('href="../en/about.html"', $html);
    }

    public function testTheLanguageSwitcherShowsConfiguredDisplayNames()
    {
        $this->source('_pages/about.md', 'About', 'Body.');

        $this->withLanguages(['en' => 'English', 'de' => 'Deutsch']);

        $html = $this->render('de/about');

        $this->assertStringContainsString('English', $html);
        $this->assertStringContainsString('Deutsch', $html);
    }

    public function testAPageFallingBackToTheCanonicalSourceIsStillFullyLocalized()
    {
        // The page has no companion source, so only its content falls back.
        $this->source('_pages/contact.md', 'Contact', 'Canonical body.');
        $this->source('_pages/about.md', 'About', 'Body.');
        $this->localizedSource('de', '_pages/about.md', 'Impressum', 'Deutscher Text.');

        $this->withSiteUrl();
        $this->withLanguages();

        $html = $this->render('de/contact');

        $this->assertStringContainsString('Canonical body.', $html);
        $this->assertStringContainsString('<html lang="de"', $html);
        $this->assertStringContainsString('rel="canonical" href="https://example.com/de/contact.html"', $html);
        $this->assertStringContainsString('href="../en/contact.html"', $html);

        // Its navigation is the German one, listing the German page of every other page.
        $this->assertStringContainsString('de/about.html', $html);
        $this->assertStringNotContainsString('en/about.html', $html);
    }

    public function testTheDocumentationSidebarOnlyListsTheRoutesOfItsOwnLanguage()
    {
        $this->source('_pages/about.md', 'About', 'Body.');
        $this->source('_docs/index.md', 'Docs', 'Body.');
        $this->source('_docs/install.md', 'Install', 'Body.');

        $this->withLanguages();

        Localization::usingLanguage('de', function (): void {
            $this->assertSame(['de/docs/install'], $this->menuRouteKeys(DocumentationSidebar::get()));
            $this->assertSame(['de/about', 'de/docs/index'], $this->menuRouteKeys(MainNavigationMenu::get()));
        });

        Localization::usingLanguage('en', function (): void {
            $this->assertSame(['en/docs/install'], $this->menuRouteKeys(DocumentationSidebar::get()));
            $this->assertSame(['en/about', 'en/docs/index'], $this->menuRouteKeys(MainNavigationMenu::get()));
        });
    }

    public function testDocumentationPagesGetALanguageSwitcherToo()
    {
        $this->restoreDocumentationSearch();

        $this->source('_docs/index.md', 'Docs', 'Body.');
        $this->source('_docs/install.md', 'Install', 'Body.');

        $this->withLanguages();

        $html = $this->render('de/docs/install');

        $this->assertStringContainsString('id="language-switcher"', $html);
        $this->assertStringContainsString('href="../../en/docs/install.html"', $html);
        $this->assertStringNotContainsString('en/docs/index.html', $html);
        $this->assertStringContainsString("initHydeSearch('../../de/docs/search.json')", $html);
        $this->assertStringNotContainsString("initHydeSearch('../../docs/search.json')", $html);
    }

    public function testTheRenderedLocaleIsRestoredAfterwards()
    {
        $this->source('_pages/about.md', 'About', 'Body.');

        $this->withLanguages();

        $locale = app()->getLocale();

        $this->render('de/about');

        $this->assertSame($locale, app()->getLocale());
    }

    public function testCurrentLanguageDoesNotLeakStaleRenderStateAfterRendering()
    {
        $this->source('_pages/about.md', 'About', 'Body.');

        $this->withLanguages();

        $this->render('de/about');

        // Render::getPage() still points at the German page, but the active locale was
        // restored, and that is the source of truth for the language currently in effect.
        $this->assertSame('en', Localization::currentLanguage());

        $this->assertStringContainsString('<html lang="en"', $this->render('en/about'));
    }

    public function testARegionalLanguageWorksEndToEnd()
    {
        $this->source('_pages/about.md', 'About', 'Canonical body.');
        $this->localizedSource('en-GB', '_pages/about.md', 'About', 'British body.');
        $this->file('lang/en_GB/main.php', "<?php\n\nreturn [\n    'greeting' => 'Cheerio!',\n];\n");

        $this->withSiteUrl();
        $this->withLanguages(['en-GB', 'sv']);

        $route = Routes::get('en-GB/about');

        $this->assertSame('en-GB/about', $route->getRouteKey());
        $this->assertSame('en-GB/about.html', $route->getOutputPath());
        $this->assertSame('_locales/en-GB/_pages/about.md', $route->getContentSourcePath());

        $html = $this->render('en-GB/about');

        $this->assertStringContainsString('<html lang="en-GB"', $html);
        $this->assertStringContainsString('hreflang="en-GB"', $html);

        // Laravel resolves translation strings for the locale form of the tag.
        Localization::usingLanguage('en-GB', function (): void {
            $this->assertSame('Cheerio!', __('main.greeting'));
        });
    }

    public function testDisablingLocalizationRendersNoLocalizationMarkup()
    {
        $this->source('_pages/about.md', 'About', 'Body.');

        $this->withSiteUrl();
        $this->withLanguages([]);

        $html = $this->render('about');

        $this->assertStringNotContainsString('id="language-switcher"', $html);
        $this->assertStringNotContainsString('hreflang', $html);
        $this->assertStringContainsString('rel="canonical" href="https://example.com/about.html"', $html);
    }

    public function testLatestPostsResolveToTheLanguageBeingRenderedWhileKeepingCanonicalCollectionKeys()
    {
        $this->file('_posts/hello.md', "---\ntitle: Hello\ndescription: English summary.\ndate: '2026-05-01 12:00'\n---\n\nEnglish post.\n");
        $this->file('_locales/de/_posts/hello.md', "---\ntitle: Hallo\ndescription: Deutsche Zusammenfassung.\ndate: '2026-05-01 12:00'\n---\n\nDeutscher Beitrag.\n");
        $this->file('_pages/posts.blade.php', "@extends('hyde::homepages.post-feed')\n");

        $this->withSiteUrl();
        $this->withLanguages();

        $this->assertCount(1, \Hyde\Pages\MarkdownPost::all());

        Localization::usingLanguage('de', function (): void {
            $latest = \Hyde\Pages\MarkdownPost::getLatestPosts();

            $this->assertInstanceOf(\Hyde\Foundation\Kernel\PageCollection::class, $latest);
            $this->assertSame(['_posts/hello.md'], $latest->keys()->all());
            $this->assertSame('Hallo', $latest->first()->title);
        });

        $germanFeed = $this->render('de/posts');

        $this->assertStringContainsString('Hallo', $germanFeed);
        $this->assertStringContainsString('Deutsche Zusammenfassung.', $germanFeed);
        $this->assertStringContainsString('href="../de/posts/hello.html"', $germanFeed);
        $this->assertStringContainsString('content="https://example.com/de/posts/hello.html"', $germanFeed);
    }

    public function testRssFeedEmitsDefaultLanguagePostsEvenWhenTheActiveAppLocaleDiffers()
    {
        $this->file('_posts/hello.md', "---\ntitle: Hello\ndescription: English summary.\ndate: '2026-05-01 12:00'\n---\n\nEnglish post.\n");
        $this->file('_locales/de/_posts/hello.md', "---\ntitle: Hallo\ndescription: Deutsche Zusammenfassung.\ndate: '2026-05-01 12:00'\n---\n\nDeutscher Beitrag.\n");

        $this->withSiteUrl();
        $this->withLanguages(['de', 'en']);

        $previousLocale = app()->getLocale();
        app()->setLocale('en');

        try {
            $xml = $this->render('feed.xml');
        } finally {
            app()->setLocale($previousLocale);
        }

        $this->assertStringContainsString('<language>de</language>', $xml);
        $this->assertStringContainsString('<title>Hallo</title>', $xml);
        $this->assertStringContainsString('<link>https://example.com/de/posts/hello.html</link>', $xml);
        $this->assertStringNotContainsString('https://example.com/posts/hello.html', $xml);
        $this->assertStringNotContainsString('https://example.com/en/posts/hello.html', $xml);
    }

    public function testSitemapUsesCompanionLastModifiedDateAndExcludesWebrootRedirect()
    {
        $this->source('_pages/about.md', 'About', 'Canonical body.');
        $this->localizedSource('de', '_pages/about.md', 'Impressum', 'Deutscher Text.');

        touch(Hyde::path('_pages/about.md'), strtotime('2025-01-10 00:00:00 UTC'));
        touch(Hyde::path('_locales/de/_pages/about.md'), strtotime('2026-06-15 00:00:00 UTC'));

        $this->withSiteUrl();
        $this->withLanguages();

        $xml = $this->render('sitemap.xml');

        $this->assertNotNull($xml);
        $this->assertStringNotContainsString('<loc>https://example.com/index.html</loc>', $xml);
        $this->assertMatchesRegularExpression('#<loc>https://example\.com/en/about\.html</loc>\s*<lastmod>2025-01-10#', $xml);
        $this->assertMatchesRegularExpression('#<loc>https://example\.com/de/about\.html</loc>\s*<lastmod>2026-06-15#', $xml);
    }

    public function testDocumentationSidebarFallsBackToLocalizedHomeAndOpensFirstGroupOnHome()
    {
        $this->source('_docs/index.md', 'Docs', 'Body.');

        $this->withLanguages();

        $onlyHome = \Hyde\Framework\Features\Navigation\NavigationMenuGenerator::handle(DocumentationSidebar::class, null, 'de');
        $this->assertSame(['de/docs/index'], $this->menuRouteKeys($onlyHome));

        $this->source('_docs/getting-started/install.md', 'Install', 'Body.');
        $this->withLanguages();

        $html = $this->render('de/docs/index');
        $this->assertStringContainsString('groupOpen: true', $html);
    }

    public function testVersionSwitcherLinksToEquivalentLocalizedDocumentationPage()
    {
        config(['docs.versions' => ['1.x', '2.x']]);

        $this->source('_docs/1.x/index.md', 'Docs v1', 'Body.');
        $this->source('_docs/1.x/install.md', 'Install v1', 'Body.');
        $this->source('_docs/2.x/index.md', 'Docs v2', 'Body.');
        $this->source('_docs/2.x/install.md', 'Install v2', 'Body.');

        $this->withLanguages();

        $germanV1Install = Routes::get('de/docs/1.x/install')->getPage();
        $equivalent = \Hyde\Framework\Features\Documentation\Versioning\DocumentationVersions::getEquivalentRoute(
            $germanV1Install,
            \Hyde\Framework\Features\Documentation\Versioning\DocumentationVersions::get('2.x')
        );

        $this->assertNotNull($equivalent);
        $this->assertSame('de/docs/2.x/install', $equivalent->getRouteKey());

        $html = $this->render('de/docs/1.x/install');
        $this->assertStringContainsString('href="../../../de/docs/2.x/install.html"', $html);
    }

    public function testLocalizedPagesPreserveCanonicalNavigationIdentityAndCoreData()
    {
        $this->source('_pages/index.md', 'Welcome', 'Body.');
        $this->source('_pages/about.md', 'About', 'Body.');
        $this->source('_pages/404.md', 'Not Found', 'Body.');

        $this->withLanguages();

        $germanIndex = Routes::get('de/index')->getPage();
        $coreData = $germanIndex->toCoreDataObject();

        $this->assertSame('index', $coreData->routeKey);
        $this->assertSame('index.html', $coreData->outputPath);

        $rebuilt = new \Hyde\Framework\Factories\NavigationDataFactory($coreData, $germanIndex->title);
        $this->assertSame('Home', $rebuilt->toArray()['label']);
        $this->assertSame(0, $rebuilt->toArray()['priority']);

        Localization::usingLanguage('de', function (): void {
            $menu = MainNavigationMenu::get();
            $this->assertSame(['de/index', 'de/about'], $menu->getItems()->map(fn ($item) => $item->getPage()->getRouteKey())->values()->all());
            $this->assertSame('Home', $menu->getItems()->first()->getLabel());
        });
    }

    public function testDynamicMarkdownSourceLinksResolveWithinTheLanguageBeingRendered()
    {
        $this->source('_pages/about.md', 'About', 'Body.');
        $this->source('_pages/contact.md', 'Contact', 'Read [About](_pages/about.md).');

        $this->withLanguages();

        $englishHtml = $this->render('en/contact');
        $germanHtml = $this->render('de/contact');

        $this->assertStringContainsString('<a href="../en/about.html">About</a>', $englishHtml);
        $this->assertStringNotContainsString('<a href="../de/about.html">About</a>', $englishHtml);

        $this->assertStringContainsString('<a href="../de/about.html">About</a>', $germanHtml);
        $this->assertStringNotContainsString('<a href="../en/about.html">About</a>', $germanHtml);
    }

    public function testLocalizedBlogPostsResolveRelativeOpenGraphImagesFromTheirLanguageDirectory()
    {
        config(['hyde.url' => null, 'hyde.cache_busting' => false]);

        $this->file('_media/cover.jpg', 'image');
        $this->file('_posts/hello.md', "---\ntitle: Hello\nimage: cover.jpg\n---\n\nBody.\n");

        $this->withLanguages();

        $html = $this->render('de/posts/hello');

        $this->assertStringContainsString('<meta property="og:image" content="../../media/cover.jpg">', $html);
    }
}
