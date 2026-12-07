<?php

declare(strict_types=1);

namespace Hyde\Framework\Testing\Feature\Commands;

use Hyde\Console\Commands\PublishCommand;
use Hyde\Console\Helpers\BasePublisher;
use Hyde\Console\Helpers\ViewsPublisher;
use Hyde\Facades\Filesystem;
use Hyde\Hyde;
use Hyde\Testing\TestCase;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\File;
use Laravel\Prompts\Key;
use Laravel\Prompts\Prompt;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

use function glob;

#[CoversClass(PublishCommand::class)]
#[CoversClass(BasePublisher::class)]
#[CoversClass(ViewsPublisher::class)]
class PublishCommandViewsTest extends TestCase
{
    public function testAllPublishesEveryView()
    {
        $count = $this->viewCount('layouts') + $this->viewCount('components');

        $this->artisan('publish --all --no-interaction')
            ->expectsOutputToContain("Published all $count views to [resources/views/vendor/hyde]")
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('resources/views/vendor/hyde/layouts/app.blade.php'));
        $this->assertFileExists(Hyde::path('resources/views/vendor/hyde/components/article-excerpt.blade.php'));
    }

    public function testLayoutsPublishesOnlyLayoutsNonInteractively()
    {
        $count = $this->viewCount('layouts');

        $this->artisan('publish --layouts --no-interaction')
            ->expectsOutputToContain("Published all $count views to [resources/views/vendor/hyde/layouts]")
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('resources/views/vendor/hyde/layouts/app.blade.php'));
        $this->assertDirectoryDoesNotExist(Hyde::path('resources/views/vendor/hyde/components'));
    }

    public function testComponentsPublishesOnlyComponentsNonInteractively()
    {
        $count = $this->viewCount('components');

        $this->artisan('publish --components --no-interaction')
            ->expectsOutputToContain("Published all $count views to [resources/views/vendor/hyde/components]")
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('resources/views/vendor/hyde/components/article-excerpt.blade.php'));
        $this->assertDirectoryDoesNotExist(Hyde::path('resources/views/vendor/hyde/layouts'));
    }

    public function testPickerCanPublishASingleView()
    {
        $this->artisan('publish --layouts')
            ->expectsQuestion('Search Hyde views to publish', '')
            ->expectsQuestion('Search Hyde views to publish', [$this->source('layouts', 'app.blade.php')])
            ->expectsOutputToContain('Published 1 view to [resources/views/vendor/hyde/layouts/app.blade.php]')
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('resources/views/vendor/hyde/layouts/app.blade.php'));
        $this->assertFileDoesNotExist(Hyde::path('resources/views/vendor/hyde/layouts/page.blade.php'));
    }

    public function testEmptyViewSelectionExitsWithoutPublishing()
    {
        $command = $this->app->make(PublishCommand::class);
        $input = new ArrayInput([], $command->getDefinition());
        $output = new BufferedOutput();
        $command->setLaravel($this->app);
        $command->setInput($input);
        $command->setOutput(new OutputStyle($input, $output));

        $publisher = new class($command) extends ViewsPublisher
        {
            protected function selectFiles(array $offered, array $labels): array
            {
                return [];
            }
        };

        $this->assertSame(0, $publisher->publish());

        $contents = $output->fetch();
        $this->assertStringContainsString('No views selected; nothing to publish.', $contents);
        $this->assertStringNotContainsString('Published', $contents);

        $this->assertDirectoryDoesNotExist(Hyde::path('resources/views/vendor/hyde'));
    }

    public function testPickerCanPublishManyViewsFromOneGroup()
    {
        $this->artisan('publish --layouts')
            ->expectsQuestion('Search Hyde views to publish', '')
            ->expectsQuestion('Search Hyde views to publish', [
                $this->source('layouts', 'app.blade.php'),
                $this->source('layouts', 'page.blade.php'),
                $this->source('layouts', 'post.blade.php'),
            ])
            ->expectsOutputToContain('Published 3 views to [resources/views/vendor/hyde/layouts]')
            ->assertExitCode(0);
    }

    public function testPickerBaseDirectorySpansGroupsWhenBothAreSelected()
    {
        $this->artisan('publish')
            ->expectsQuestion('What do you want to publish?', 'views')
            ->expectsQuestion('Search Hyde views to publish', '')
            ->expectsQuestion('Search Hyde views to publish', [
                $this->source('layouts', 'app.blade.php'),
                $this->source('components', 'article-excerpt.blade.php'),
            ])
            ->expectsOutputToContain('Published 2 views to [resources/views/vendor/hyde]')
            ->assertExitCode(0);
    }

    public function testBaseDirectoryIgnoresSharedSegmentsAfterPathsDiverge()
    {
        $command = $this->app->make(PublishCommand::class);
        $input = new ArrayInput([], $command->getDefinition());
        $publisher = new class($command) extends ViewsPublisher
        {
            public function exposeBaseDirectory(array $files): string
            {
                return $this->baseDirectory($files);
            }
        };

        $this->assertSame('resources/views/vendor/hyde', $publisher->exposeBaseDirectory([
            'resources/views/vendor/hyde/layouts/page.blade.php',
            'resources/views/vendor/hyde/components/page.blade.php',
        ]));
    }

    public function testLayoutsPickerIsPrefilteredWithGroupPrefixedLabels()
    {
        $output = $this->runViewsPicker(['--layouts' => true], [Key::DOWN, Key::SPACE, Key::ENTER]);

        Prompt::assertOutputContains('Search Hyde views to publish');
        Prompt::assertOutputContains('Use --all, --layouts or --components to publish in bulk.');
        Prompt::assertOutputContains('layouts/app.blade.php');
        Prompt::assertOutputDoesntContain('components/');
        Prompt::assertOutputDoesntContain('All views');

        $this->assertStringContainsString('Published 1 view', $output->fetch());
        $this->assertFileExists(Hyde::path('resources/views/vendor/hyde/layouts/app.blade.php'));
        $this->assertDirectoryDoesNotExist(Hyde::path('resources/views/vendor/hyde/components'));
    }

    public function testPickerFiltersTheViewsAsYouType()
    {
        $output = $this->runViewsPicker(['--components' => true], ['code-block', Key::DOWN, Key::SPACE, Key::ENTER]);

        // Without the typed filter, the first row would be article-excerpt, so publishing the code block
        // is what proves the query narrowed the list.
        Prompt::assertOutputContains('markdown/code-block.blade.php');

        $this->assertStringContainsString('Published 1 view to [resources/views/vendor/hyde/components/markdown/code-block.blade.php]', $output->fetch());
    }

    public function testComponentsPickerIsPrefiltered()
    {
        $this->runViewsPicker(['--components' => true], [Key::SPACE, Key::ENTER]);

        Prompt::assertOutputContains('components/article-excerpt.blade.php');
        Prompt::assertOutputDoesntContain('layouts/');
    }

    public function testPickerCanSubmitAnEmptySelection()
    {
        $output = $this->runViewsPicker(['--layouts' => true], [Key::ENTER]);

        $this->assertStringContainsString('No views selected; nothing to publish.', $output->fetch());
        $this->assertDirectoryDoesNotExist(Hyde::path('resources/views/vendor'));
    }

    public function testViewOptionPublishesOneNamedView()
    {
        $this->artisan('publish --view=components/markdown/code-block.blade.php --no-interaction')
            ->expectsOutputToContain('Published 1 view to [resources/views/vendor/hyde/components/markdown/code-block.blade.php]')
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('resources/views/vendor/hyde/components/markdown/code-block.blade.php'));
        $this->assertFileDoesNotExist(Hyde::path('resources/views/vendor/hyde/layouts/app.blade.php'));
    }

    // The command prints destinations, so a path copied out of the list of files it held back has to resolve.
    public function testViewOptionAcceptsAPublishedPathCopiedFromTheKeptList()
    {
        $this->artisan('publish --layouts --no-interaction')->assertExitCode(0);
        File::put(Hyde::path('resources/views/vendor/hyde/layouts/app.blade.php'), 'MODIFIED BY USER');
        File::put(Hyde::path('resources/views/vendor/hyde/layouts/page.blade.php'), 'ALSO MODIFIED');

        $this->artisan('publish --layouts --no-interaction')
            ->expectsOutput('Run again with --force to replace them all. Use --view=resources/views/vendor/hyde/layouts/app.blade.php --force for just one.')
            ->assertExitCode(0);

        // The exact command the hint printed, replacing the file it named and leaving the other one alone.
        $this->artisan('publish --view=resources/views/vendor/hyde/layouts/app.blade.php --force --no-interaction')
            ->expectsOutputToContain('Published 1 view to [resources/views/vendor/hyde/layouts/app.blade.php]')
            ->assertExitCode(0);

        $this->assertNotSame('MODIFIED BY USER', File::get(Hyde::path('resources/views/vendor/hyde/layouts/app.blade.php')));
        $this->assertSame('ALSO MODIFIED', File::get(Hyde::path('resources/views/vendor/hyde/layouts/page.blade.php')));
    }

    public function testViewOptionAcceptsAPathWithoutTheBladeExtension()
    {
        $this->artisan('publish --view=components/markdown/code-block --no-interaction')
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('resources/views/vendor/hyde/components/markdown/code-block.blade.php'));
    }

    public function testViewOptionCanBeRepeated()
    {
        $this->artisan('publish --view=layouts/app.blade.php --view=components/link.blade.php --no-interaction')
            ->expectsOutputToContain('Published 2 views to [resources/views/vendor/hyde]')
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('resources/views/vendor/hyde/layouts/app.blade.php'));
        $this->assertFileExists(Hyde::path('resources/views/vendor/hyde/components/link.blade.php'));
    }

    public function testViewOptionSuggestsTheMatchingPathsWhenItDoesNotMatch()
    {
        // The group prefix is part of the path, so a bare file name is answered with the paths that contain it.
        $this->artisan('publish --view=code-block --no-interaction')
            ->expectsOutput('No view matches [code-block].')
            ->expectsOutput('Did you mean:')
            ->expectsOutputToContain('components/markdown/code-block.blade.php')
            ->assertExitCode(1);

        $this->assertDirectoryDoesNotExist(Hyde::path('resources/views/vendor'));
    }

    public function testViewOptionShowsAnExamplePathWhenNothingMatches()
    {
        $this->artisan('publish --view=nope --no-interaction')
            ->expectsOutput('No view matches [nope].')
            ->expectsOutput('Try a path like layouts/app.blade.php, or omit --view to pick from a list.')
            ->assertExitCode(1);
    }

    public function testViewOptionPublishesNothingWhenOneOfSeveralPathsIsWrong()
    {
        $this->artisan('publish --view=layouts/app.blade.php --view=nope --no-interaction')
            ->expectsOutput('No view matches [nope].')
            ->assertExitCode(1);

        $this->assertDirectoryDoesNotExist(Hyde::path('resources/views/vendor'));
    }

    public function testIdenticalViewsAreSkippedAsAlreadyCurrent()
    {
        $this->seedAllViews();

        $this->artisan('publish --all --no-interaction')
            ->expectsOutputToContain('45 views already up to date and skipped.')
            ->assertExitCode(0);
    }

    public function testDivergentViewsAreKeptNonInteractivelyWithoutForce()
    {
        $this->seedAllViews();
        $target = $this->modifyPublishedView();

        $this->artisan('publish --all --no-interaction')
            ->expectsOutput('1 view differs from the current default and was left unchanged:')
            ->expectsOutputToContain('resources/views/vendor/hyde/layouts/app.blade.php')
            ->expectsOutput('Run again with --force to replace it.')
            ->assertExitCode(0);

        $this->assertSame('MODIFIED BY USER', File::get($target));
    }

    public function testADivergentViewDoesNotHoldBackTheRestOfTheRun()
    {
        $this->artisan('publish --layouts --no-interaction')->assertExitCode(0);

        $target = $this->modifyPublishedView();

        // The one divergent layout is kept, while every component still publishes.
        $this->artisan('publish --all --no-interaction')
            ->expectsOutputToContain('1 view differs from the current default and was left unchanged:')
            ->assertExitCode(0);

        $this->assertSame('MODIFIED BY USER', File::get($target));
        $this->assertFileExists(Hyde::path('resources/views/vendor/hyde/components/markdown/code-block.blade.php'));
    }

    public function testARunThatKeepsEveryFileStillSucceeds()
    {
        $this->artisan('publish --layouts --no-interaction')->assertExitCode(0);

        foreach (glob(Hyde::path('resources/views/vendor/hyde/layouts/*.blade.php')) as $file) {
            File::put($file, 'MODIFIED BY USER');
        }

        // Keeping every file is a reported outcome, not an error, so the exit code stays clean.
        $this->artisan('publish --layouts --no-interaction')
            ->expectsOutputToContain('differ from the current defaults and were left unchanged:')
            ->assertExitCode(0);
    }

    public function testForceOverwritesModifiedViews()
    {
        $this->seedAllViews();
        $target = $this->modifyPublishedView();

        $this->artisan('publish --all --force --no-interaction')
            ->assertExitCode(0);

        $this->assertNotSame('MODIFIED BY USER', File::get($target));
        $this->assertSame(File::get(Hyde::path($this->source('layouts', 'app.blade.php'))), File::get($target));
    }

    public function testCopyFailureFailsWithoutReportingSuccess()
    {
        app()->instance(\Illuminate\Filesystem\Filesystem::class, new class extends \Illuminate\Filesystem\Filesystem
        {
            public function copy($path, $target): bool
            {
                return false;
            }
        });

        $this->artisan('publish --layouts --no-interaction')
            ->expectsOutputToContain('Error: Failed to copy')
            ->doesntExpectOutputToContain('Published')
            ->assertExitCode(1);

        $this->assertFileDoesNotExist(Hyde::path('resources/views/vendor/hyde/layouts/app.blade.php'));
    }

    public function testInvalidViewDoesNotStopValidViewsFromPublishing()
    {
        $command = $this->app->make(PublishCommand::class);
        $input = new ArrayInput([], $command->getDefinition());
        $output = new BufferedOutput();
        $command->setLaravel($this->app);
        $command->setInput($input);
        $command->setOutput(new OutputStyle($input, $output));

        $validSource = $this->source('layouts', 'app.blade.php');
        $missingSource = $this->source('layouts', 'missing-view.blade.php');

        $publisher = new class($command, $validSource, $missingSource) extends ViewsPublisher
        {
            public function __construct(PublishCommand $command, protected string $validSource, protected string $missingSource)
            {
                parent::__construct($command);
            }

            protected function collectOfferedFiles(): array
            {
                return [
                    [
                        $this->missingSource => 'resources/views/vendor/hyde/layouts/missing-view.blade.php',
                        $this->validSource => 'resources/views/vendor/hyde/layouts/app.blade.php',
                    ],
                    [
                        $this->missingSource => 'layouts/missing-view.blade.php',
                        $this->validSource => 'layouts/app.blade.php',
                    ],
                ];
            }

            protected function selectFiles(array $offered, array $labels): array
            {
                return array_keys($offered);
            }
        };

        $this->assertSame(1, $publisher->publish());

        $contents = $output->fetch();
        $this->assertStringContainsString('Skipped [resources/views/vendor/hyde/layouts/missing-view.blade.php]: ['.$missingSource.'] is not a readable file, or the destination is not a file.', $contents);
        $this->assertStringContainsString('Published 1 view to [resources/views/vendor/hyde/layouts/app.blade.php]', $contents);
        $this->assertFileDoesNotExist(Hyde::path('resources/views/vendor/hyde/layouts/missing-view.blade.php'));
        $this->assertFileExists(Hyde::path('resources/views/vendor/hyde/layouts/app.blade.php'));
    }

    public function testTheConflictPromptListsEveryDivergentFile()
    {
        $this->seedAllViews();

        File::put(Hyde::path('resources/views/vendor/hyde/layouts/app.blade.php'), 'MODIFIED BY USER');
        File::put(Hyde::path('resources/views/vendor/hyde/layouts/page.blade.php'), 'ALSO MODIFIED');

        $this->artisan('publish --all')
            ->expectsOutput('2 files differ from the current defaults:')
            ->expectsOutputToContain('resources/views/vendor/hyde/layouts/app.blade.php')
            ->expectsOutputToContain('resources/views/vendor/hyde/layouts/page.blade.php')
            ->expectsQuestion('Publish the current defaults over them?', 'keep')
            ->expectsOutput('Run again with --force to replace them all. Use --view=resources/views/vendor/hyde/layouts/app.blade.php --force for just one.')
            ->assertExitCode(0);

        $this->assertSame('MODIFIED BY USER', File::get(Hyde::path('resources/views/vendor/hyde/layouts/app.blade.php')));
    }

    public function testInteractiveConflictPromptCanReplace()
    {
        $this->seedAllViews();
        $target = $this->modifyPublishedView();

        $this->artisan('publish --all')
            ->expectsQuestion('Publish the current default over it?', 'replace')
            ->expectsOutputToContain('Published 1 view to [resources/views/vendor/hyde/layouts/app.blade.php]')
            ->assertExitCode(0);

        $this->assertNotSame('MODIFIED BY USER', File::get($target));
    }

    public function testInteractiveConflictPromptCanKeep()
    {
        $this->seedAllViews();
        $target = $this->modifyPublishedView();

        $this->artisan('publish --all')
            ->expectsQuestion('Publish the current default over it?', 'keep')
            ->expectsOutputToContain('1 view differs from the current default and was left unchanged:')
            ->assertExitCode(0);

        $this->assertSame('MODIFIED BY USER', File::get($target));
    }

    public function testInteractiveConflictPromptCanCancel()
    {
        $this->seedAllViews();
        $target = $this->modifyPublishedView();

        $this->artisan('publish --all')
            ->expectsQuestion('Publish the current default over it?', 'cancel')
            ->expectsOutputToContain('Cancelled. No views were published.')
            ->assertExitCode(0);

        $this->assertSame('MODIFIED BY USER', File::get($target));
    }

    public function testCancellingAfterAViewDestinationErrorFailsWithoutPublishing()
    {
        $target = Hyde::path('resources/views/vendor/hyde/layouts/app.blade.php');
        $invalidTarget = Hyde::path('resources/views/vendor/hyde/layouts/page.blade.php');
        File::makeDirectory($invalidTarget, recursive: true);
        File::put($target, 'MODIFIED BY USER');

        $this->artisan('publish --all')
            ->expectsOutputToContain('Skipped [resources/views/vendor/hyde/layouts/page.blade.php]')
            ->expectsQuestion('Publish the current default over it?', 'cancel')
            ->expectsOutputToContain('Cancelled. No views were published.')
            ->assertExitCode(1);

        $this->assertSame('MODIFIED BY USER', File::get($target));
        $this->assertDirectoryExists($invalidTarget);
        $this->assertDirectoryDoesNotExist(Hyde::path('resources/views/vendor/hyde/components'));
    }

    public function testMixedRunReportsPublishedAlongsideAlreadyCurrentViews()
    {
        // Seed only the layouts so they are already current, then publish everything: components copy, layouts skip.
        $this->artisan('publish --layouts --no-interaction')->assertExitCode(0);

        $components = $this->viewCount('components');
        $layouts = $this->viewCount('layouts');

        $this->artisan('publish --all --no-interaction')
            ->expectsOutputToContain("Published $components views to [resources/views/vendor/hyde/components]")
            ->expectsOutputToContain("$layouts views already up to date and skipped.")
            ->doesntExpectOutputToContain('Published all')
            ->assertExitCode(0);
    }

    protected function viewCount(string $group): int
    {
        return Filesystem::findFiles("packages/framework/resources/views/$group", '.blade.php', true)->count();
    }

    protected function source(string $group, string $file): string
    {
        return (is_dir(Hyde::path('packages')) ? 'packages' : 'vendor/hyde')."/framework/resources/views/$group/$file";
    }

    /** Publish every view so subsequent runs see identical (already current) destinations. */
    protected function seedAllViews(): void
    {
        $this->artisan('publish --all --no-interaction')->assertExitCode(0);
    }

    /** Modify one already-published view so it is seen as user-modified, and return its target path. */
    protected function modifyPublishedView(): string
    {
        $target = Hyde::path('resources/views/vendor/hyde/layouts/app.blade.php');
        File::put($target, 'MODIFIED BY USER');

        return $target;
    }

    /** Drive the interactive picker with faked keystrokes and return the buffered output. */
    protected function runViewsPicker(array $parameters, array $keys): BufferedOutput
    {
        $this->skipWhenPromptsAreUnavailable();

        Prompt::fake($keys);

        $command = $this->app->make(PublishCommand::class);
        $input = new ArrayInput($parameters, $command->getDefinition());
        $output = new BufferedOutput();
        $command->setLaravel($this->app);
        $command->setInput($input);
        $command->setOutput(new OutputStyle($input, $output));
        $command->handle();

        return $output;
    }

    protected function tearDown(): void
    {
        app()->forgetInstance(\Illuminate\Filesystem\Filesystem::class);

        ViewsPromptsReset::resetFallbacks();

        if (File::isDirectory(Hyde::path('resources/views/vendor'))) {
            File::deleteDirectory(Hyde::path('resources/views/vendor'));
        }

        parent::tearDown();
    }

    /** Hyde disables Laravel Prompts on Windows, so the interactive flows are not reachable there. */
    /** Laravel Prompts cannot render on native Windows, so only the keystroke-driven tests are skipped there. */
    protected function skipWhenPromptsAreUnavailable(): void
    {
        if (windows_os()) {
            $this->markTestSkipped('Laravel Prompts does not render on native Windows.');
        }
    }
}

abstract class ViewsPromptsReset extends Prompt
{
    // Workaround for https://github.com/laravel/prompts/issues/158
    public static function resetFallbacks(): void
    {
        static::$shouldFallback = false;
    }
}
