<?php

declare(strict_types=1);

namespace Hyde\Console\Commands;

use Hyde\Console\Concerns\Command;
use Hyde\Console\Helpers\ConfigsPublisher;
use Hyde\Console\Helpers\PagesPublisher;
use Hyde\Console\Helpers\ViewsPublisher;
use Illuminate\Support\Arr;
use Symfony\Component\Console\Input\InputOption;

use function array_filter;
use function array_keys;
use function count;
use function defined;
use function stream_isatty;
use function sprintf;
use function Laravel\Prompts\select;

/**
 * Publish the Hyde Blade views, starter pages, and config files.
 */
class PublishCommand extends Command
{
    /** @var string */
    protected $signature = 'publish
        {--layouts : Scope publishing to the Hyde layout views}
        {--components : Scope publishing to the Hyde component views}
        {--all : Publish all Hyde views without the picker}
        {--page= : Publish a starter page, optionally by name (e.g. --page=welcome)}
        {--configs : Publish the Hyde config files}
        {--force : Replace files that differ from the current defaults}';

    /** @var string */
    protected $description = 'Publish Hyde views, starter pages, and config files for customization';

    protected function configure(): void
    {
        $this->addOption('view', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
            'Publish a single view by path, such as --view=components/markdown/code-block.blade.php');
        $this->addOption('to', null, InputOption::VALUE_REQUIRED, 'Destination path for a published page (pages only)');
    }

    protected function safeHandle(): int
    {
        $conflict = $this->findConflictingOptions();

        if ($conflict !== null) {
            $this->error($conflict);

            return Command::FAILURE;
        }

        if ($this->wantsToPublishPage()) {
            return (new PagesPublisher($this))->publish();
        }

        if ($this->wantsToPublishViews()) {
            return (new ViewsPublisher($this))->publish();
        }

        if ($this->option('configs')) {
            return (new ConfigsPublisher($this))->publish();
        }

        // Without a prompt the wizard would take its own default and publish something nobody chose.
        if (! $this->canPrompt()) {
            return $this->failWithUsageHint();
        }

        return $this->runWizard();
    }

    /**
     * Laravel configures a Symfony-based fallback for every prompt (see ConfiguresPrompts), including on
     * native Windows, so the platform does not decide this. What remains is whether anyone is there to
     * answer: without a terminal, Laravel Prompts resolves to its default, which would read as an empty
     * selection rather than the whole scope a non-interactive run is meant to publish.
     */
    public function canPrompt(): bool
    {
        if (! $this->input->isInteractive()) {
            return false;
        }

        return (defined('STDIN') && stream_isatty(STDIN)) || $this->laravel->runningUnitTests();
    }

    /**
     * Find the first option combination that asks for two different things, so that no flag is quietly
     * ignored by whichever target happens to be resolved first.
     */
    protected function findConflictingOptions(): ?string
    {
        if ($this->option('page') === '') {
            return 'Name the page to publish, such as --page=welcome, or use --page on its own to pick one.';
        }

        $targets = array_keys(array_filter([
            'views' => $this->wantsToPublishViews(),
            'a page' => $this->wantsToPublishPage(),
            'config files' => (bool) $this->option('configs'),
        ]));

        if (count($targets) > 1) {
            return sprintf('Publish %s in separate runs.', Arr::join($targets, ', ', ' and '));
        }

        if ($this->option('layouts') && $this->option('components')) {
            return 'Publish layouts and components in separate runs, or use --all to publish both.';
        }

        if ($this->option('view') !== [] && ($this->option('all') || $this->option('layouts') || $this->option('components'))) {
            return 'Publish named views and a whole group in separate runs.';
        }

        if ($this->option('to') !== null && ! $this->wantsToPublishPage()) {
            return 'Use --to only when publishing a page.';
        }

        return null;
    }

    protected function runWizard(): int
    {
        $choice = select('What do you want to publish?', [
            'views' => 'Views — customize Hyde Blade layouts and components',
            'page' => 'A starter page — copy a homepage, 404, or other default page',
            'configs' => 'Config files — copy Hyde\'s config files into your project',
            'cancel' => 'Cancel',
        ], 'views');

        return match ($choice) {
            'views' => (new ViewsPublisher($this))->publish(),
            'page' => (new PagesPublisher($this))->publish(),
            'configs' => (new ConfigsPublisher($this))->publish(),
            default => Command::SUCCESS, // Cancelling is a clean exit, not an error.
        };
    }

    protected function wantsToPublishViews(): bool
    {
        return $this->option('layouts') || $this->option('components') || $this->option('all') || $this->option('view') !== [];
    }

    /**
     * The --page flag is value-optional, so a bare --page and an absent --page both read as null
     * via option(). We check Symfony's parsed options for its presence to tell the two apart.
     */
    protected function wantsToPublishPage(): bool
    {
        return $this->option('page') !== null || $this->input->hasParameterOption('--page');
    }

    protected function failWithUsageHint(): int
    {
        $this->error('Nothing to publish. Try:');
        $this->line('  php hyde publish --all');
        $this->line('  php hyde publish --layouts');
        $this->line('  php hyde publish --view=components/markdown/code-block.blade.php');
        $this->line('  php hyde publish --page=welcome');
        $this->line('  php hyde publish --configs');

        return Command::FAILURE;
    }
}
