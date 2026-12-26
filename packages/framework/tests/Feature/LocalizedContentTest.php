<?php

declare(strict_types=1);

namespace Hyde\Framework\Testing\Feature;

use Hyde\Hyde;
use Hyde\Testing\TestCase;
use Hyde\Pages\MarkdownPage;
use Hyde\Pages\InMemoryPage;
use Hyde\Facades\Localization;
use Hyde\Testing\LocalizesSites;
use Hyde\Foundation\Facades\Routes;
use Illuminate\Support\Facades\App;
use InvalidArgumentException;

/**
 * Tests the content model of the site localization feature: how one authored page becomes
 * the pages and routes of each language, and where each one takes its content from.
 *
 * @see \Hyde\Facades\Localization
 */
#[\PHPUnit\Framework\Attributes\CoversClass(Localization::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\Hyde\Pages\Concerns\BaseMarkdownPage::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\Hyde\Foundation\Kernel\PageCollection::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\Hyde\Foundation\Kernel\RouteCollection::class)]
class LocalizedContentTest extends TestCase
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

    public function testSourceFileRemainsOnePageWhenLocalized()
    {
        $this->source('_pages/about.md', 'About', 'Canonical body.');
        $this->localizedSource('de', '_pages/about.md', 'Impressum', 'Deutscher Text.');

        $this->withLanguages();

        $this->assertSame(['_pages/about.md'], Hyde::pages()->keys()->all());
    }

    public function testSourceFileFansOutIntoOneRoutePerLanguage()
    {
        $this->source('_pages/about.md', 'About', 'Canonical body.');

        $this->withLanguages();

        $this->assertSame(['en/about', 'de/about'], Routes::all()
            ->filter(fn ($route): bool => $route->getPage() instanceof MarkdownPage)
            ->keys()->all());
    }

    public function testCompanionSourceSuppliesBothContentAndFrontMatter()
    {
        $this->source('_pages/about.md', 'About', 'Canonical body.');
        $this->localizedSource('de', '_pages/about.md', 'Impressum', 'Deutscher Text.');

        $this->withLanguages();

        $english = Routes::get('en/about')->getPage();
        $german = Routes::get('de/about')->getPage();

        $this->assertSame('About', $english->title);
        $this->assertSame('Impressum', $german->title);

        $this->assertStringContainsString('Canonical body.', $english->markdown->body());
        $this->assertStringContainsString('Deutscher Text.', $german->markdown->body());
    }

    public function testPageWithoutCompanionSourceFallsBackToTheCanonicalContent()
    {
        $this->source('_pages/contact.md', 'Contact', 'Canonical body.');

        $this->withLanguages();

        $german = Routes::get('de/contact')->getPage();

        $this->assertSame('Contact', $german->title);
        $this->assertStringContainsString('Canonical body.', $german->markdown->body());

        // The content falls back, but the page is still compiled for its own language.
        $this->assertSame('de', $german->getLanguage());
    }

    public function testSourcePathStaysCanonicalWhileTheContentSourcePathReportsTheCompanion()
    {
        $this->source('_pages/about.md', 'About', 'Canonical body.');
        $this->localizedSource('de', '_pages/about.md', 'Impressum', 'Deutscher Text.');

        $this->withLanguages();

        $german = Routes::get('de/about')->getPage();

        $this->assertSame('_pages/about.md', $german->getSourcePath());
        $this->assertSame('_locales/de/_pages/about.md', $german->getContentSourcePath());
    }

    public function testContentSourcePathIsTheCanonicalSourceWhenThereIsNoCompanion()
    {
        $this->source('_pages/contact.md', 'Contact', 'Canonical body.');

        $this->withLanguages();

        $german = Routes::get('de/contact')->getPage();

        $this->assertSame('_pages/contact.md', $german->getSourcePath());
        $this->assertSame('_pages/contact.md', $german->getContentSourcePath());
    }

    public function testCompanionSourcesAreNotDiscoveredAsPagesOfTheirOwn()
    {
        $this->source('_pages/about.md', 'About', 'Canonical body.');
        $this->localizedSource('de', '_pages/about.md', 'Impressum', 'Deutscher Text.');

        $this->withLanguages();

        $this->assertCount(1, Hyde::pages());
        $this->assertNull(Routes::all()->get('_locales/de/_pages/about'));
    }

    public function testLanguagesCanBeConfiguredWithDisplayNames()
    {
        $this->withLanguages(['en' => 'English', 'de' => 'Deutsch']);

        $this->assertSame(['en', 'de'], Localization::languages());
        $this->assertSame('Deutsch', Localization::label('de'));
    }

    public function testLanguagesConfiguredAsAListUseTheirCodeAsTheirName()
    {
        $this->withLanguages(['en', 'de']);

        $this->assertSame(['en', 'de'], Localization::languages());
        $this->assertSame('de', Localization::label('de'));
    }

    public function testWithLanguageRejectsALanguageThatIsNotConfigured()
    {
        $this->source('_pages/about.md', 'About', 'Canonical body.');

        $this->withLanguages();

        $page = Hyde::pages()->getPage('_pages/about.md');

        $this->expectException(InvalidArgumentException::class);

        $page->withLanguage('fr');
    }

    public function testWithLanguageRejectsAPathLikeValue()
    {
        $this->source('_pages/about.md', 'About', 'Canonical body.');

        $this->withLanguages();

        $page = Hyde::pages()->getPage('_pages/about.md');

        $this->expectException(InvalidArgumentException::class);

        $page->withLanguage('../foo');
    }

    public function testValidBcp47StyleLanguageTagsAreAccepted()
    {
        $this->withLanguages(['en', 'sv', 'de', 'en-GB', 'zh-Hant', 'es-419', 'sr-Latn-RS']);

        $this->assertSame(['en', 'sv', 'de', 'en-GB', 'zh-Hant', 'es-419', 'sr-Latn-RS'], Localization::languages());
    }

    /** @return array<string, array{0: string}> */
    public static function malformedLanguageIdentifierProvider(): array
    {
        return [
            'path traversal' => ['../de'],
            'extra segment' => ['de/foo'],
            'backslash' => ['de\\foo'],
            'contains space' => ['de foo'],
            'leading hyphen' => ['-de'],
            'trailing hyphen' => ['de-'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('malformedLanguageIdentifierProvider')]
    public function testMalformedLanguageIdentifiersFailEarly(string $language)
    {
        config(['localization.languages' => [$language]]);

        $this->expectException(\Hyde\Framework\Exceptions\InvalidConfigurationException::class);

        Localization::languages();
    }

    public function testCaseInsensitiveDuplicateLanguageIdentifiersFailEarly()
    {
        config(['localization.languages' => ['en', 'EN']]);

        $this->expectException(\Hyde\Framework\Exceptions\InvalidConfigurationException::class);

        Localization::languages();
    }

    public function testCurrentLanguageFallsBackToTheDefaultLanguageWhenTheActiveLocaleMatchesNoConfiguredLanguage()
    {
        $this->withLanguages(['en', 'de']);

        $locale = App::getLocale();

        // Something outside Hyde's own render context can set the active locale to a value
        // that is not one of the site's configured languages, unlike usingLanguage(), which
        // only ever installs a language that HydePage::withLanguage() has already validated.
        App::setLocale('fr');

        try {
            $this->assertSame('en', Localization::currentLanguage());
        } finally {
            App::setLocale($locale);
        }
    }

    public function testAlternatesReturnsEmptyForANonLocalizablePage()
    {
        $this->withLanguages();

        $page = new InMemoryPage('sitemap.xml', localizable: false);

        $this->assertSame([], Localization::alternates($page));
    }

    public function testLocalizationIsDisabledWhenNoLanguagesAreConfigured()
    {
        $this->source('_pages/about.md', 'About', 'Canonical body.');

        $this->withLanguages([]);

        $this->assertFalse(Localization::enabled());
        $this->assertNull(Localization::currentLanguage());

        $page = Hyde::pages()->getPage('_pages/about.md');

        $this->assertNull($page->getLanguage());
        $this->assertSame('about', $page->getRouteKey());
        $this->assertSame('about.html', $page->getOutputPath());
        $this->assertSame(['about'], Routes::all()->keys()->all());
    }

    public function testACustomPageSubclassOverridingTheUnlocalizedPathMethodsStillGetsLocalized()
    {
        $this->withLanguages();

        $variant = (new \Hyde\Support\Models\Route(new CustomUnlocalizedPathPage('test')))->forLanguage('de');

        $this->assertSame('de/custom/test', $variant->getRouteKey());
        $this->assertSame('de/custom/test.html', $variant->getOutputPath());
    }

    public function testSavingACompanionBackedVariantWritesToTheCompanionFile()
    {
        $this->source('_pages/about.md', 'About', 'Canonical body.');
        $this->localizedSource('de', '_pages/about.md', 'Impressum', 'Deutscher Text.');

        $this->withLanguages();

        /** @var MarkdownPage $german */
        $german = Routes::get('de/about')->getPage();
        $german->markdown = new \Hyde\Markdown\Models\Markdown('Aktualisierter Text.');
        $german->save();

        $this->assertStringContainsString('Canonical body.', file_get_contents(Hyde::path('_pages/about.md')));
        $this->assertStringContainsString('Aktualisierter Text.', file_get_contents(Hyde::path('_locales/de/_pages/about.md')));
        $this->assertStringContainsString('title: Impressum', file_get_contents(Hyde::path('_locales/de/_pages/about.md')));
    }

    public function testSavingAFallbackVariantWritesToTheCanonicalSourceWithoutCreatingACompanion()
    {
        $this->source('_pages/about.md', 'About', 'Canonical body.');

        $this->withLanguages();

        /** @var MarkdownPage $english */
        $english = Routes::get('en/about')->getPage();
        $english->markdown = new \Hyde\Markdown\Models\Markdown('Updated canonical body.');
        $english->save();

        $this->assertStringContainsString('Updated canonical body.', file_get_contents(Hyde::path('_pages/about.md')));
        $this->assertFileDoesNotExist(Hyde::path('_locales/en/_pages/about.md'));
    }
}

class CustomUnlocalizedPathPage extends \Hyde\Pages\Concerns\HydePage
{
    public static string $sourceDirectory = 'source';
    public static string $outputDirectory = 'output';
    public static string $sourceExtension = '.md';
    public static string $template = 'template';

    protected function unlocalizedRouteKey(): string
    {
        return 'custom/'.$this->identifier;
    }

    protected function unlocalizedOutputPath(): string
    {
        return 'custom/'.$this->identifier.'.html';
    }

    public function compile(): string
    {
        return '';
    }
}
