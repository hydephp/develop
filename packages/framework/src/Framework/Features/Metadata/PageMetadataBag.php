<?php

declare(strict_types=1);

namespace Hyde\Framework\Features\Metadata;

use Hyde\Hyde;
use Hyde\Facades\Meta;
use Hyde\Facades\Localization;
use Hyde\Pages\Concerns\HydePage;
use Hyde\Pages\MarkdownPost;
use Hyde\Foundation\Kernel\Hyperlinks;

use function assert;
use function substr_count;
use function str_repeat;

class PageMetadataBag extends MetadataBag
{
    protected HydePage $page;

    public function __construct(HydePage $page)
    {
        $this->page = $page;

        $this->generate();
    }

    protected function generate(): void
    {
        $this->addDynamicPageMetadata($this->page);
    }

    protected function addDynamicPageMetadata(HydePage $page): void
    {
        if ($page->getCanonicalUrl()) {
            $this->add(Meta::link('canonical', $page->getCanonicalUrl()));
        }

        if ($page->has('description')) {
            $this->add(Meta::name('description', $page->data('description')));
            $this->add(Meta::property('description', $page->data('description')));
        }

        if ($page->has('title')) {
            $this->add(Meta::name('twitter:title', $page->title()));
            $this->add(Meta::property('title', $page->title()));
        }

        if ($page instanceof MarkdownPost) {
            $this->addMetadataForMarkdownPost($page);
        }

        $this->addAlternateLanguageMetadata($page);
    }

    /**
     * Link the page to the other language versions of itself, so that search engines
     * serve the right one, instead of treating them as duplicates of each other.
     *
     * Needs absolute URLs to be meaningful, so it is skipped without a configured site URL.
     */
    protected function addAlternateLanguageMetadata(HydePage $page): void
    {
        if (! Hyde::hasSiteUrl()) {
            return;
        }

        $alternates = Localization::alternates($page);

        if ($alternates === []) {
            return;
        }

        foreach ($alternates as $language => $path) {
            $this->add(Meta::link('alternate', Hyde::url($path), [
                'hreflang' => $language,
            ]));
        }

        // The default-language alternate is the right target for visitors whose language
        // none of the variants above matches, as it is the same page, in the language a
        // visitor is served when none of their preferred languages is available.

        $defaultLanguage = Localization::defaultLanguage();

        assert($defaultLanguage !== null);

        $this->add(Meta::link('alternate', Hyde::url($alternates[$defaultLanguage]), [
            'hreflang' => 'x-default',
        ]));
    }

    protected function addMetadataForMarkdownPost(MarkdownPost $page): void
    {
        $this->addPostMetadataIfExists($page, 'author');
        $this->addPostMetadataIfExists($page, 'category', 'keywords');

        if ($page->getCanonicalUrl()) {
            $this->add(Meta::name('url', $page->getCanonicalUrl()));
            $this->add(Meta::property('url', $page->getCanonicalUrl()));
        }

        if ($page->has('date')) {
            $this->add(Meta::property('og:article:published_time', $page->date->datetime));
        }

        if ($page->has('image')) {
            $this->add(Meta::property('image', $this->resolveImageLink((string) $page->data('image'))));
        }

        $this->add(Meta::property('type', 'article'));
    }

    protected function addPostMetadataIfExists(MarkdownPost $page, string $property, ?string $name = null): void
    {
        if ($page->has($property)) {
            $this->add(Meta::name($name ?? $property, (string) $page->data($property)));
        }
    }

    protected function resolveImageLink(string $image): string
    {
        // Since this is run before the page is rendered, we don't have the currentPage property.
        // So we need to run some of the same calculations here to resolve the image path link.
        return Hyperlinks::isRemote($image) ? $image : $this->calculatePathTraversal().$image;
    }

    private function calculatePathTraversal(): string
    {
        $depth = substr_count(MarkdownPost::outputDirectory().'/'.$this->page->identifier, '/')
            + ($this->page->getLanguage() === null ? 0 : 1);

        return str_repeat('../', $depth);
    }
}
