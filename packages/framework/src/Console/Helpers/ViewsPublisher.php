<?php

declare(strict_types=1);

namespace Hyde\Console\Helpers;

use Hyde\Console\Concerns\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

use function array_filter;
use function array_keys;
use function array_merge;
use function array_slice;
use function array_values;
use function count;
use function in_array;
use function reset;
use function sprintf;
use function Hyde\normalize_slashes;
use function Laravel\Prompts\multisearch;

/**
 * @internal This helper is scoped to the publish command and should not be used elsewhere.
 */
class ViewsPublisher extends BasePublisher
{
    protected const NOUN = 'view';

    /**
     * Every file's outcome is decided, and conflicts resolved, before anything is written — so cancelling
     * never leaves a half-published tree.
     */
    public function publish(): int
    {
        [$offered, $labels] = $this->collectOfferedFiles();

        $selected = $this->selectFiles($offered, $labels);

        if ($selected === null) {
            return Command::FAILURE; // A guidance message was already printed.
        }

        $selected = Arr::only($offered, $selected);

        if ($selected === []) {
            $this->command->infoComment('No views selected; nothing to publish.');

            return Command::SUCCESS;
        }

        [$copy, $current, $blocked] = $this->decide($selected);

        $choice = $this->resolveBlocked($blocked);

        if ($choice === BlockedFilesChoice::Cancel) {
            $this->command->infoComment('Cancelled. No views were published.');

            return $this->hasPolicyErrors() ? Command::FAILURE : Command::SUCCESS;
        }

        $kept = $choice === BlockedFilesChoice::Keep ? $blocked : [];
        $published = $this->recordsToMap(array_merge($copy, $choice === BlockedFilesChoice::Replace ? $blocked : []));

        foreach ($published as $source => $target) {
            $this->copy($source, $target);
        }

        $this->reportOutcome(array_values($published), array_values($current), array_values($this->recordsToMap($kept)), count($offered));

        return $this->hasPolicyErrors() ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @return array{0: array<string, string>, 1: array<string, string>} A tuple of [source => target] and [source => group-prefixed label] for the offered files.
     */
    protected function collectOfferedFiles(): array
    {
        $offered = [];
        $labels = [];

        foreach ($this->groups() as $key => $group) {
            foreach ($group->publishableFilesMap() as $source => $target) {
                $offered[$source] = $target;
                $labels[$source] = $key.'/'.Str::after($source, $group->source.'/');
            }
        }

        return [$offered, $labels];
    }

    /** @return array<string, \Hyde\Console\Helpers\ViewPublishGroup> The offered groups, keyed by short name and filtered by --layouts/--components. */
    protected function groups(): array
    {
        $groups = [
            'layouts' => ViewPublishGroup::fromGroup('hyde-layouts'),
            'components' => ViewPublishGroup::fromGroup('hyde-components'),
        ];

        if ($this->command->option('layouts')) {
            return Arr::only($groups, ['layouts']);
        }

        if ($this->command->option('components')) {
            return Arr::only($groups, ['components']);
        }

        return $groups;
    }

    /**
     * @param  array<string, string>  $offered
     * @param  array<string, string>  $labels
     * @return array<string>|null The selected source keys, or null when a --view path matched nothing.
     */
    protected function selectFiles(array $offered, array $labels): ?array
    {
        if ($this->command->option('view') !== []) {
            return $this->resolveRequestedViews($this->command->option('view'), $labels, $offered);
        }

        // A run that cannot be asked publishes its whole scope, which is what --all asks for explicitly.
        if ($this->command->option('all') || ! $this->command->canPrompt()) {
            return array_keys($offered);
        }

        return $this->promptForViews($labels);
    }

    /**
     * --force applies to the whole run, so a list of several also names how to replace just one, using the
     * first listed path so the example can be copied as it stands.
     *
     * @param  array<string>  $kept
     */
    protected function forceHint(array $kept): string
    {
        return count($kept) === 1
            ? parent::forceHint($kept)
            : parent::forceHint($kept).sprintf(' Use --view=%s --force for just one.', reset($kept));
    }

    /**
     * There are far too many views to arrow through, so the picker filters as you type.
     *
     * @param  array<string, string>  $labels
     * @return array<int|string> The selected source keys.
     */
    protected function promptForViews(array $labels): array
    {
        return multisearch(
            label: 'Search Hyde views to publish',
            options: fn (string $search): array => $search === ''
                ? $labels
                : array_filter($labels, fn (string $label): bool => Str::contains($label, $search, ignoreCase: true)),
            placeholder: 'Type to filter; space selects, enter confirms',
            scroll: 10,
            hint: 'Use --all, --layouts or --components to publish in bulk.'
        );
    }

    /**
     * @param  array<string>  $requested
     * @param  array<string, string>  $labels
     * @param  array<string, string>  $offered
     * @return array<string>|null
     */
    protected function resolveRequestedViews(array $requested, array $labels, array $offered): ?array
    {
        $sources = [];

        foreach ($requested as $path) {
            $source = $this->findView($path, $labels, $offered);

            if ($source === null) {
                $this->reportUnknownView($path, $labels);

                return null;
            }

            $sources[] = $source;
        }

        return $sources;
    }

    /**
     * Find the view the given path names, with or without the Blade extension.
     *
     * The destination is matched as well as the picker label, because the paths this command prints are
     * destinations: a path copied out of the list of files it held back resolves to the view it names.
     *
     * @param  array<string, string>  $labels
     * @param  array<string, string>  $offered
     */
    protected function findView(string $path, array $labels, array $offered): ?string
    {
        $candidates = [normalize_slashes($path), normalize_slashes($path).'.blade.php'];

        foreach ($labels as $source => $label) {
            if (in_array($label, $candidates, true) || in_array($offered[$source], $candidates, true)) {
                return $source;
            }
        }

        return null;
    }

    /** @param  array<string, string>  $labels */
    protected function reportUnknownView(string $path, array $labels): void
    {
        $this->command->error("No view matches [$path].");

        $matches = array_filter($labels, fn (string $label): bool => Str::contains($label, $path, ignoreCase: true));

        if ($matches === []) {
            $this->command->line(sprintf('Try a path like %s, or omit --view to pick from a list.', reset($labels)));

            return;
        }

        $this->command->line('Did you mean:');

        foreach (array_slice($matches, 0, 5) as $label) {
            $this->command->line('  '.$label);
        }
    }

    /**
     * @param  array<string, string>  $selected
     * @return array{0: array<array{source: string, target: string, absolute: string}>, 1: array<string, string>, 2: array<array{source: string, target: string, absolute: string}>} A tuple of [copy records, already-current map, blocked records].
     */
    protected function decide(array $selected): array
    {
        $copy = [];
        $current = [];
        $blocked = [];

        foreach ($selected as $source => $target) {
            $action = OverwritePolicy::decide($source, $target);
            $record = ['source' => $source, 'target' => $target, 'absolute' => $target];

            if ($action === OverwriteAction::Copy) {
                $copy[] = $record;
            } elseif ($action === OverwriteAction::Skip) {
                $current[$source] = $target;
            } elseif ($action === OverwriteAction::Error) {
                $this->reportPolicyError($source, $target);
            } else {
                $blocked[] = $record;
            }
        }

        return [$copy, $current, $blocked];
    }

    /**
     * @param  array<array{source: string, target: string, absolute: string}>  $records
     * @return array<string, string>
     */
    protected function recordsToMap(array $records): array
    {
        $map = [];

        foreach ($records as $record) {
            $map[$record['source']] = $record['target'];
        }

        return $map;
    }
}
