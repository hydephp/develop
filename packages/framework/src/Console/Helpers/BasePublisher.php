<?php

declare(strict_types=1);

namespace Hyde\Console\Helpers;

use Hyde\Console\Commands\PublishCommand;
use Hyde\Facades\Filesystem;
use Illuminate\Support\Str;
use RuntimeException;

use function count;
use function explode;
use function implode;
use function reset;
use function sprintf;
use function Laravel\Prompts\select;

/**
 * @internal Shared filesystem operations for the publish command helpers.
 */
abstract class BasePublisher
{
    protected const NOUN = 'file';

    protected int $policyErrors = 0;

    public function __construct(protected PublishCommand $command)
    {
    }

    /**
     * Decide what to do with the files the policy held back because they differ from the current defaults.
     *
     * @param  array<array{source: string, target: string, absolute: string}>  $blocked
     */
    protected function resolveBlocked(array $blocked): BlockedFilesChoice
    {
        if ($blocked === [] || $this->command->option('force')) {
            return BlockedFilesChoice::Replace;
        }

        // Without a prompt we keep the files and publish the rest; the report says what was kept.
        if (! $this->command->canPrompt()) {
            return BlockedFilesChoice::Keep;
        }

        $single = count($blocked) === 1;

        $choice = select($this->warnAboutBlockedFiles($blocked), [
            'keep' => $single ? 'Keep my version' : 'Keep my versions',
            'replace' => $single ? 'Replace it with the current default' : 'Replace them with the current defaults',
            'cancel' => 'Cancel',
        ], 'keep');

        return match ($choice) {
            'replace' => BlockedFilesChoice::Replace,
            'keep' => BlockedFilesChoice::Keep,
            default => BlockedFilesChoice::Cancel,
        };
    }

    /**
     * The paths are listed above the prompt rather than inside its label, which a long path would overflow.
     *
     * @param  array<array{source: string, target: string, absolute: string}>  $blocked
     */
    protected function warnAboutBlockedFiles(array $blocked): string
    {
        $single = count($blocked) === 1;

        $this->command->warn($single
            ? '1 file differs from the current default:'
            : sprintf('%d files differ from the current defaults:', count($blocked)));

        foreach ($blocked as $record) {
            $this->command->line('  '.$record['target']);
        }

        $this->command->newLine();

        return $single
            ? 'Publish the current default over it?'
            : 'Publish the current defaults over them?';
    }

    /**
     * A source that is missing or unreadable, or a destination that is a directory, means the project is in a
     * state publishing cannot reason about, so the item is skipped and the run fails.
     */
    protected function reportPolicyError(string $source, string $target): void
    {
        $this->policyErrors++;

        $this->command->error("Skipped [$target]: [$source] is not a readable file, or the destination is not a file.");
    }

    protected function hasPolicyErrors(): bool
    {
        return $this->policyErrors > 0;
    }

    /**
     * @param  array<string>  $published  The project-relative paths actually written.
     * @param  array<string>  $current  The paths left alone because they already match.
     * @param  array<string>  $kept  The paths left alone because they differ from the current defaults.
     * @param  int|null  $offeredTotal  The size of the offered set, when "all" is worth saying.
     */
    protected function reportOutcome(array $published, array $current, array $kept = [], ?int $offeredTotal = null): void
    {
        if ($published !== []) {
            $this->command->infoComment($this->publishedLine($published, $offeredTotal));
        }

        if ($current !== []) {
            $this->command->infoComment($this->currentLine(count($current)));
        }

        if ($kept !== []) {
            $this->command->newLine();
            $this->command->warn($this->keptLine(count($kept)));

            foreach ($kept as $target) {
                $this->command->line('  '.$target);
            }

            $this->command->line($this->forceHint($kept));
        }
    }

    /** @param  array<string>  $published */
    protected function publishedLine(array $published, ?int $offeredTotal): string
    {
        $count = count($published);

        if ($count === 1) {
            return sprintf('Published 1 %s to [%s]', static::NOUN, reset($published));
        }

        // "all N" is only true of the whole offered set; anything in place or held back drops the count.
        return sprintf(
            'Published %s%d %s to [%s]',
            $count === $offeredTotal ? 'all ' : '', $count, Str::plural(static::NOUN, $count), $this->baseDirectory($published)
        );
    }

    /** @param  array<string>  $kept */
    protected function forceHint(array $kept): string
    {
        return 'Run again with --force to replace '.(count($kept) === 1 ? 'it.' : 'them all.');
    }

    protected function currentLine(int $count): string
    {
        return sprintf('%s already up to date and skipped.', $this->itemCount($count));
    }

    protected function keptLine(int $count): string
    {
        return $count === 1
            ? sprintf('1 %s differs from the current default and was left unchanged:', static::NOUN)
            : sprintf('%s differ from the current defaults and were left unchanged:', $this->itemCount($count));
    }

    protected function itemCount(int $count): string
    {
        return $count.' '.Str::plural(static::NOUN, $count);
    }

    /**
     * Find the most specific common parent directory shared by the given paths.
     *
     * @param  array<string>  $files
     */
    protected function baseDirectory(array $files): string
    {
        $partsMap = collect($files)->map(fn (string $file): array => explode('/', $file));
        $commonParts = [];

        foreach ($partsMap->first() as $index => $part) {
            foreach ($partsMap as $parts) {
                if (! isset($parts[$index]) || $parts[$index] !== $part) {
                    break 2;
                }
            }

            $commonParts[] = $part;
        }

        return implode('/', $commonParts);
    }

    protected function copy(string $source, string $target): void
    {
        Filesystem::ensureParentDirectoryExists($target);

        if (! Filesystem::copy($source, $target)) {
            throw new RuntimeException("Failed to copy [$source] to [$target].");
        }
    }
}
