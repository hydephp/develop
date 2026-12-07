<?php

declare(strict_types=1);

namespace Hyde\Console\Helpers;

use Hyde\Console\Concerns\Command;
use Hyde\Foundation\Providers\ConfigurationServiceProvider;
use Hyde\Hyde;
use Illuminate\Support\Arr;
use Illuminate\Support\ServiceProvider;

use function array_combine;
use function array_filter;
use function array_keys;
use function array_values;
use function count;
use function in_array;
use function sprintf;
use function Laravel\Prompts\multiselect;

/**
 * @internal This helper is scoped to the publish command and should not be used elsewhere.
 */
class ConfigsPublisher extends BasePublisher
{
    protected const NOUN = 'config file';

    /** The Laravel publish tag that defines which config files Hyde owns. */
    protected const TAG = 'hyde-config';

    /**
     * A config file exists to be edited, so one already in place is never offered for overwriting the way
     * a view is: only the missing files are published, and --force resets the ones you choose.
     */
    public function publish(): int
    {
        [$missing, $existing] = $this->decide();

        $reset = $this->selectFilesToReset($existing);

        $published = $missing + $reset;

        foreach ($published as $source => $target) {
            $this->copy($source, $target);
        }

        $this->report($published, Arr::except($existing, array_keys($reset)));

        return $this->hasPolicyErrors() ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @return array{0: array<string, string>, 1: array<string, string>} A tuple of the missing and the
     *                                                                   already-published files, as source => target.
     */
    protected function decide(): array
    {
        $missing = [];
        $existing = [];

        foreach ($this->publishableFiles() as $source => $target) {
            $action = OverwritePolicy::decide($source, $target);

            if ($action === OverwriteAction::Copy) {
                $missing[$source] = $target;
            } elseif ($action === OverwriteAction::Error) {
                $this->reportPolicyError($source, $target);
            } else {
                $existing[$source] = $target;
            }
        }

        return [$missing, $existing];
    }

    /**
     * @param  array<string, string>  $existing
     * @return array<string, string> The files to reset to their defaults.
     */
    protected function selectFilesToReset(array $existing): array
    {
        if ($existing === [] || ! $this->command->option('force')) {
            return [];
        }

        if (! $this->command->canPrompt()) {
            return $existing;
        }

        $targets = array_values($existing);

        $selected = multiselect(
            'Which config files should be reset to their defaults?',
            array_combine($targets, $targets),
            hint: 'Space to select, enter to confirm.'
        );

        return array_filter($existing, fn (string $target): bool => in_array($target, $selected, true));
    }

    /** @return array<string, string> Hyde's config file sources mapped to their project destinations. */
    protected function publishableFiles(): array
    {
        $paths = ServiceProvider::pathsToPublish(ConfigurationServiceProvider::class, static::TAG);

        return collect($paths)->mapWithKeys(fn (string $target, string $source): array => [
            $source => Hyde::pathToRelative($target),
        ])->all();
    }

    /**
     * @param  array<string, string>  $published  The files actually written (source => target).
     * @param  array<string, string>  $kept  The files left alone because they are already published.
     */
    protected function report(array $published, array $kept): void
    {
        $this->reportOutcome(
            array_values($published), array_values($kept), offeredTotal: count($published) + count($kept)
        );

        if ($kept !== [] && ! $this->command->option('force')) {
            $this->command->line('Run again with --force to reset them to their defaults.');
        }
    }

    /** A config file is meant to be edited, so one already in place is not "up to date", just already there. */
    protected function currentLine(int $count): string
    {
        return sprintf('%s already published and left alone.', $this->itemCount($count));
    }
}
