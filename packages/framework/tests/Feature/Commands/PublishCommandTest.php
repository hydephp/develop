<?php

declare(strict_types=1);

namespace Hyde\Framework\Testing\Feature\Commands;

use Hyde\Console\Commands\PublishCommand;
use Hyde\Hyde;
use Hyde\Testing\TestCase;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Console\Exception\CommandNotFoundException;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

#[CoversClass(PublishCommand::class)]
class PublishCommandTest extends TestCase
{
    protected bool $restoreIndexPage = false;

    protected ?string $originalIndexPage = null;

    protected function tearDown(): void
    {
        if (File::isDirectory(Hyde::path('resources/views/vendor'))) {
            File::deleteDirectory(Hyde::path('resources/views/vendor'));
        }

        if ($this->restoreIndexPage) {
            if ($this->originalIndexPage === null) {
                File::delete(Hyde::path('_pages/index.blade.php'));
            } else {
                File::put(Hyde::path('_pages/index.blade.php'), $this->originalIndexPage);
            }
        }

        parent::tearDown();
    }

    public function testViewsAndAPageCannotBePublishedInOneRun()
    {
        $this->artisan('publish --all --page=welcome')
            ->expectsOutputToContain('Publish views and a page in separate runs.')
            ->assertExitCode(1);
    }

    public function testViewsAndConfigFilesCannotBePublishedInOneRun()
    {
        $this->artisan('publish --components --configs')
            ->expectsOutputToContain('Publish views and config files in separate runs.')
            ->assertExitCode(1);
    }

    public function testAPageAndConfigFilesCannotBePublishedInOneRun()
    {
        $this->artisan('publish --page=welcome --configs')
            ->expectsOutputToContain('Publish a page and config files in separate runs.')
            ->assertExitCode(1);
    }

    public function testEveryRequestedTargetIsNamedInTheConflict()
    {
        $this->artisan('publish --all --page=welcome --configs')
            ->expectsOutputToContain('Publish views, a page and config files in separate runs.')
            ->assertExitCode(1);
    }

    public function testViewOptionCannotBeCombinedWithAll()
    {
        $this->artisan('publish --view=layouts/app.blade.php --all')
            ->expectsOutputToContain('Publish named views and a whole group in separate runs.')
            ->assertExitCode(1);
    }

    public function testViewOptionCannotBeCombinedWithAGroupScope()
    {
        $this->artisan('publish --components --view=components/link.blade.php')
            ->expectsOutputToContain('Publish named views and a whole group in separate runs.')
            ->assertExitCode(1);

        $this->artisan('publish --layouts --view=layouts/app.blade.php')
            ->expectsOutputToContain('Publish named views and a whole group in separate runs.')
            ->assertExitCode(1);

        $this->assertDirectoryDoesNotExist(Hyde::path('resources/views/vendor'));
    }

    public function testAllSkipsThePickerWithinAScopedGroup()
    {
        $this->artisan('publish --layouts --all')
            ->expectsOutputToContain('Published all 10 views to [resources/views/vendor/hyde/layouts]')
            ->assertExitCode(0);
    }

    public function testLayoutsAndComponentsAreMutuallyExclusive()
    {
        $this->artisan('publish --layouts --components')
            ->expectsOutputToContain('Publish layouts and components in separate runs, or use --all to publish both.')
            ->assertExitCode(1);
    }

    public function testToOptionRequiresThePageFlag()
    {
        $this->artisan('publish --to=_pages/index.blade.php')
            ->expectsOutputToContain('Use --to only when publishing a page.')
            ->assertExitCode(1);
    }

    public function testToOptionRequiresANamedPageNotABarePageFlag()
    {
        $this->artisan('publish --page --to=_pages/index.blade.php')
            ->expectsOutputToContain('--to is only valid when publishing a single page. Use --page=NAME with --to.')
            ->assertExitCode(1);
    }

    // Laravel Prompts resolves to its own default without a terminal, which would have the wizard choose
    // views and publish all of them, so a run that cannot be asked gets the usage hint instead.
    public function testTheWizardIsNotRunWhenThereIsNoTerminalToAnswerIt()
    {
        $command = $this->app->make(PublishCommand::class);
        $input = new ArrayInput([], $command->getDefinition());
        $input->setInteractive(false);
        $output = new BufferedOutput();

        $command->setLaravel($this->app);
        $command->setInput($input);
        $command->setOutput(new OutputStyle($input, $output));

        $this->assertSame(1, $command->handle());
        $this->assertStringContainsString('Nothing to publish. Try:', $output->fetch());
        $this->assertDirectoryDoesNotExist(Hyde::path('resources/views/vendor'));
    }

    public function testNonInteractiveWithNoActionableFlagsFailsWithUsageHint()
    {
        $this->artisan('publish --no-interaction')
            ->expectsOutput('Nothing to publish. Try:')
            ->expectsOutput('  php hyde publish --all')
            ->expectsOutput('  php hyde publish --layouts')
            ->expectsOutput('  php hyde publish --page=welcome')
            ->assertExitCode(1);
    }

    public function testLayoutsFlagRoutesToViews()
    {
        $this->artisan('publish --layouts --no-interaction')
            ->expectsOutputToContain('views to [resources/views/vendor/hyde/layouts]')
            ->assertExitCode(0);
    }

    public function testComponentsFlagRoutesToViews()
    {
        $this->artisan('publish --components --no-interaction')
            ->expectsOutputToContain('views to [resources/views/vendor/hyde/components]')
            ->assertExitCode(0);
    }

    public function testAllFlagRoutesToViews()
    {
        $this->artisan('publish --all --no-interaction')
            ->expectsOutputToContain('Published all')
            ->assertExitCode(0);
    }

    public function testBarePageFlagRoutesToPages()
    {
        $this->artisan('publish --page --no-interaction')
            ->expectsOutputToContain('No page specified for publishing. Provide one, for example --page=welcome.')
            ->assertExitCode(1);
    }

    public function testPageFlagWithEmptyValueFailsBeforeTheWizard()
    {
        $this->artisan('publish --page= --no-interaction')
            ->expectsOutputToContain('Name the page to publish, such as --page=welcome, or use --page on its own to pick one.')
            ->assertExitCode(1);
    }

    public function testPageFlagWithNameRoutesToPages()
    {
        $this->artisan('publish --page=nonexistent --no-interaction')
            ->expectsOutputToContain('The page [nonexistent] does not exist.')
            ->assertExitCode(1);
    }

    public function testProgrammaticBarePageFlagRoutesToPages()
    {
        $this->assertSame(1, Artisan::call('publish', [
            '--page' => null,
            '--no-interaction' => true,
        ]));

        $this->assertStringContainsString(
            'No page specified for publishing. Provide one, for example --page=welcome.',
            Artisan::output()
        );
    }

    public function testProgrammaticEmptyPageFlagFailsBeforeTheWizard()
    {
        $this->assertSame(1, Artisan::call('publish', [
            '--page' => '',
            '--no-interaction' => true,
        ]));

        $this->assertStringContainsString(
            'Name the page to publish, such as --page=welcome, or use --page on its own to pick one.',
            Artisan::output()
        );
    }

    public function testProgrammaticPageNameRoutesToPages()
    {
        $this->assertSame(1, Artisan::call('publish', [
            '--page' => 'nonexistent',
            '--no-interaction' => true,
        ]));

        $this->assertStringContainsString('The page [nonexistent] does not exist.', Artisan::output());
    }

    public function testWizardRoutesToViews()
    {
        $appLayout = (is_dir(Hyde::path('packages')) ? 'packages' : 'vendor/hyde').'/framework/resources/views/layouts/app.blade.php';

        $this->artisan('publish')
            ->expectsQuestion('What do you want to publish?', 'views')
            ->expectsQuestion('Search Hyde views to publish', '')
            ->expectsQuestion('Search Hyde views to publish', [$appLayout])
            ->expectsOutputToContain('Published 1 view')
            ->assertExitCode(0);
    }

    public function testWizardRoutesToPages()
    {
        // Route through the wizard into the real pages flow. A deliberately changed target makes the overwrite
        // guard prove the wizard reached PagesPublisher without depending on the repository fixture contents.
        $this->modifyDefaultHomePage();

        $this->artisan('publish')
            ->expectsQuestion('What do you want to publish?', 'page')
            ->expectsQuestion('Select pages to publish', ['welcome'])
            ->expectsQuestion('Publish the current default over it?', 'keep')
            ->expectsOutputToContain('1 page differs from the current default and was left unchanged:')
            ->assertExitCode(0);
    }

    protected function modifyDefaultHomePage(): void
    {
        $target = Hyde::path('_pages/index.blade.php');

        $this->restoreIndexPage = true;
        $this->originalIndexPage = File::exists($target) ? File::get($target) : null;

        File::put($target, 'MODIFIED BY USER');
    }

    public function testWizardCancelExitsCleanlyWithoutPublishing()
    {
        $this->artisan('publish')
            ->expectsQuestion('What do you want to publish?', 'cancel')
            ->doesntExpectOutputToContain('Published')
            ->assertExitCode(0);
    }

    public function testUnknownOptionIsNotSwallowed()
    {
        // A typo for --layouts must surface Symfony's native error, not be eaten by our
        // raw-flag interception (which only short-circuits --tag/--provider/--config).
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The "--layout" option does not exist.');

        $this->artisan('publish --layout')->run();
    }

    public function testViewOptionRequiresAValue()
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The "--view" option requires a value.');

        $this->artisan('publish --view')->run();
    }

    public function testToOptionRequiresAValue()
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The "--to" option requires a value.');

        $this->artisan('publish --page=welcome --to')->run();
    }

    public function testArbitrarySourcePathArgumentIsRejected()
    {
        // The command declares no arguments, so a stray source path is rejected outright
        // rather than being interpreted as a publishable target.
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No arguments expected for "publish" command, got "resources/views/foo.blade.php".');

        $this->artisan('publish resources/views/foo.blade.php')->run();
    }

    public function testRemovedLegacyPublishViewsCommandRaisesCommandNotFound()
    {
        $this->expectException(CommandNotFoundException::class);
        $this->expectExceptionMessage('The command "publish:views" does not exist.');

        $this->artisan('publish:views')->run();
    }

    public function testRemovedLegacyPublishHomepageCommandRaisesCommandNotFound()
    {
        $this->expectException(CommandNotFoundException::class);
        $this->expectExceptionMessage('The command "publish:homepage" does not exist.');

        $this->artisan('publish:homepage')->run();
    }

    public function testRemovedLegacyPublishConfigsCommandRaisesCommandNotFound()
    {
        $this->expectException(CommandNotFoundException::class);
        $this->expectExceptionMessage('The command "publish:configs" does not exist.');

        $this->artisan('publish:configs')->run();
    }
}
