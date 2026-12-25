<?php

declare(strict_types=1);

namespace Hyde\Console\Helpers;

use Hyde\Console\Concerns\Command;
use Hyde\Hyde;
use Hyde\Pages\BladePage;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

use function array_filter;
use function array_map;
use function array_merge;
use function array_values;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_string;
use function reset;
use function sprintf;
use function Hyde\normalize_slashes;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * @internal This helper is scoped to the publish command and should not be used elsewhere.
 */
class PagesPublisher extends BasePublisher
{
    protected const NOUN = 'page';

    /** Sentinel key for the "Custom path…" row in the destination prompt; real targets are source paths, so it never collides. */
    protected const CUSTOM = '__hyde_custom_target__';

    /** @var array<array{page: PublishablePage, target: string}> Pages skipped because the destination is already up to date. */
    protected array $current = [];

    /** @var array<array{page: PublishablePage, target: string}> Destinations left unchanged because they differ from the current defaults. */
    protected array $kept = [];

    public function publish(): int
    {
        // One --to path cannot stand in for the several pages a bare --page may select.
        if ($this->command->option('to') !== null && ! $this->hasNamedPage()) {
            $this->command->error('--to is only valid when publishing a single page. Use --page=NAME with --to.');

            return Command::FAILURE;
        }

        $pages = $this->selectPages();

        if ($pages === null) {
            return Command::FAILURE; // A guidance message was already printed.
        }

        if ($pages === []) {
            $this->command->infoComment('No pages selected; nothing to publish.');

            return Command::SUCCESS;
        }

        $resolved = $this->resolveDestinations($pages);

        if ($resolved === null) {
            return Command::FAILURE; // A guidance message was already printed.
        }

        if (! $this->assertNoDestinationConflicts($resolved)) {
            return Command::FAILURE;
        }

        $written = $this->write($resolved);

        if ($written === null) {
            $this->command->infoComment('Cancelled. No pages were published.');

            return $this->hasPolicyErrors() ? Command::FAILURE : Command::SUCCESS;
        }

        $this->report($written);

        return $this->hasPolicyErrors() ? Command::FAILURE : Command::SUCCESS;
    }

    /** @return array<PublishablePage>|null The selected pages, or null when the run should fail (message printed). */
    protected function selectPages(): ?array
    {
        if ($this->hasNamedPage()) {
            $name = (string) $this->command->option('page');
            $page = $this->findPage($name);

            if ($page === null) {
                $this->command->error("The page [$name] does not exist.");
                $this->command->line('Available pages: '.implode(', ', array_map(fn (PublishablePage $page): string => $page->key, PublishablePages::all())));

                return null;
            }

            return [$page];
        }

        if (! $this->command->canPrompt()) {
            $this->command->error('No page specified for publishing. Provide one, for example --page=welcome.');

            return null;
        }

        return $this->promptForPages();
    }

    /** @return array<PublishablePage> */
    protected function promptForPages(): array
    {
        $options = [];

        foreach (PublishablePages::all() as $page) {
            $options[$page->key] = $this->pickerLabel($page);
        }

        $selected = multiselect('Select pages to publish', $options, hint: 'Space to select, enter to confirm.');

        // Cast defends against PHP coercing a numeric key such as '404' to an int on the way back through the prompt.
        return array_map(fn (int|string $key): PublishablePage => $this->findPage((string) $key), $selected);
    }

    protected function pickerLabel(PublishablePage $page): string
    {
        return sprintf('%s — %s', $page->label, $page->description);
    }

    /**
     * @param  array<PublishablePage>  $pages
     * @return array<array{page: PublishablePage, target: string}>|null Null when resolution failed or was cancelled.
     */
    protected function resolveDestinations(array $pages): ?array
    {
        $resolved = [];

        foreach ($pages as $page) {
            $target = $this->resolveTarget($page);

            if ($target === null) {
                return null; // A guidance message was already printed.
            }

            $resolved[] = ['page' => $page, 'target' => $this->normalizeTargetPath($target)];
        }

        return $resolved;
    }

    protected function resolveTarget(PublishablePage $page): ?string
    {
        if ($this->command->option('to') !== null) {
            return $this->validateCustomTarget((string) $this->command->option('to'));
        }

        // Only prompt when the destination is genuinely ambiguous: a page with one sensible default is never asked about.
        if ($page->alternativeTargets !== [] && $this->command->canPrompt()) {
            return $this->promptForTarget($page);
        }

        return $page->defaultTarget;
    }

    protected function promptForTarget(PublishablePage $page): ?string
    {
        $options = [$page->defaultTarget => sprintf('%s (default)', $page->defaultTarget)];

        foreach ($page->alternativeTargets as $path => $label) {
            $options[$path] = sprintf('%s (%s)', $path, $label);
        }

        $options[self::CUSTOM] = 'Custom path…';

        $choice = (string) select(sprintf('Where should "%s" be published?', $page->label), $options);

        return $choice === self::CUSTOM ? $this->promptForCustomTarget() : $choice;
    }

    protected function promptForCustomTarget(): string
    {
        $path = text(
            label: 'Enter a Blade page source path',
            placeholder: $this->exampleTargetPath(),
            required: true,
            validate: fn (string $value): ?string => $this->isValidCustomTarget($value) ? null : $this->customTargetPromptError()
        );

        return $this->normalizeTargetPath($path);
    }

    /** Validate a user-supplied destination against the Blade page source directory and extension. */
    protected function validateCustomTarget(string $path): ?string
    {
        if (! $this->isValidCustomTarget($path)) {
            $this->command->error($this->customTargetOptionError());

            return null;
        }

        return $this->normalizeTargetPath($path);
    }

    protected function isValidCustomTarget(string $path): bool
    {
        if (in_array('..', $this->pathSegments($path), true)) {
            return false;
        }

        $normalized = $this->normalizeTargetPath($path);

        return $this->targetIsWithinSourceDirectory($normalized)
            && Str::endsWith($normalized, BladePage::sourceExtension());
    }

    /** Normalize a project-relative path so that equivalent spellings of the same destination compare equal. */
    protected function normalizeTargetPath(string $path): string
    {
        return implode('/', $this->pathSegments($path));
    }

    /** @return array<string> */
    protected function pathSegments(string $path): array
    {
        return array_values(array_filter(
            explode('/', normalize_slashes($path)),
            fn (string $segment): bool => $segment !== '' && $segment !== '.'
        ));
    }

    protected function targetIsWithinSourceDirectory(string $target): bool
    {
        $sourceDirectory = $this->normalizeTargetPath(BladePage::sourceDirectory());

        return $sourceDirectory === '' || Str::startsWith($target, "$sourceDirectory/");
    }

    protected function customTargetOptionError(): string
    {
        return sprintf(
            'The --to path must be within %s and end in %s, for example %s.',
            $this->sourceDirectoryLabel(),
            BladePage::sourceExtension(),
            $this->exampleTargetPath()
        );
    }

    protected function customTargetPromptError(): string
    {
        return sprintf('The path must be within %s and end in %s.', $this->sourceDirectoryLabel(), BladePage::sourceExtension());
    }

    protected function sourceDirectoryLabel(): string
    {
        $sourceDirectory = $this->normalizeTargetPath(BladePage::sourceDirectory());

        return $sourceDirectory === '' ? 'the project root' : "$sourceDirectory/";
    }

    protected function exampleTargetPath(): string
    {
        return $this->normalizeTargetPath(BladePage::sourcePath('example'));
    }

    /** @param  array<array{page: PublishablePage, target: string}>  $resolved */
    protected function assertNoDestinationConflicts(array $resolved): bool
    {
        $labelsByTarget = [];

        foreach ($resolved as $entry) {
            $labelsByTarget[$entry['target']][] = $entry['page']->label;
        }

        foreach ($labelsByTarget as $target => $labels) {
            if (count($labels) > 1) {
                $this->command->error(sprintf('%s target %s.', Arr::join($labels, ', ', ' and '), $target));
                $this->command->line('Pick one, or set --to for each.');

                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<array{page: PublishablePage, target: string}>  $resolved
     * @return array<array{page: PublishablePage, target: string, source: string, absolute: string}>|null The pages actually written, or null when the run was cancelled.
     */
    protected function write(array $resolved): ?array
    {
        $copy = [];
        $blocked = [];

        foreach ($resolved as $entry) {
            $record = [
                'page' => $entry['page'],
                'target' => $entry['target'],
                'source' => Hyde::vendorPath($entry['page']->source),
                'absolute' => Hyde::path($entry['target']),
            ];

            $action = OverwritePolicy::decide($record['source'], $record['absolute']);

            if ($action === OverwriteAction::Copy) {
                $copy[] = $record;
            } elseif ($action === OverwriteAction::Skip) {
                $this->current[] = ['page' => $record['page'], 'target' => $record['target']];
            } elseif ($action === OverwriteAction::Error) {
                $this->reportPolicyError($record['source'], $record['absolute']);
            } else {
                $blocked[] = $record;
            }
        }

        $choice = $this->resolveBlocked($blocked);

        if ($choice === BlockedFilesChoice::Cancel) {
            return null;
        }

        $this->kept = $choice === BlockedFilesChoice::Keep
            ? array_map(fn (array $record): array => ['page' => $record['page'], 'target' => $record['target']], $blocked)
            : [];

        $written = array_merge($copy, $choice === BlockedFilesChoice::Replace ? $blocked : []);

        foreach ($written as $record) {
            $this->copy($record['source'], $record['absolute']);
        }

        return $written;
    }

    /** @param  array<array{page: PublishablePage, target: string, source: string, absolute: string}>  $written */
    protected function report(array $written): void
    {
        $this->reportOutcome(
            array_map(fn (array $record): string => $record['target'], $written),
            array_map(fn (array $entry): string => $entry['target'], $this->current),
            array_map(fn (array $entry): string => $entry['target'], $this->kept)
        );
    }

    /**
     * --force applies to the whole run, so a list of several also names how to replace just one, naming the
     * first kept page so the example can be copied as it stands.
     *
     * @param  array<string>  $kept
     */
    protected function forceHint(array $kept): string
    {
        return count($kept) === 1
            ? parent::forceHint($kept)
            : parent::forceHint($kept).sprintf(' Use --page=%s --force for just one.', reset($this->kept)['page']->key);
    }

    /** Whether a specific page name was supplied via --page=NAME (as opposed to a bare --page or the wizard). */
    protected function hasNamedPage(): bool
    {
        $name = $this->command->option('page');

        return is_string($name) && $name !== '';
    }

    /** Find a page by key, comparing the ->key property so a numeric key such as '404' is never lost to array coercion. */
    protected function findPage(string $name): ?PublishablePage
    {
        foreach (PublishablePages::all() as $page) {
            if ($page->key === $name) {
                return $page;
            }
        }

        return null;
    }
}
