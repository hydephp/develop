<?php

declare(strict_types=1);

namespace Hyde\Framework\Testing\Feature\Commands;

use Hyde\Console\Commands\PublishCommand;
use Hyde\Console\Helpers\BasePublisher;
use Hyde\Console\Helpers\OverwritePolicy;
use Hyde\Console\Helpers\PagesPublisher;
use Hyde\Console\Helpers\PublishablePage;
use Hyde\Console\Helpers\PublishablePages;
use Hyde\Hyde;
use Hyde\Pages\BladePage;
use Hyde\Testing\TestCase;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\File;
use Laravel\Prompts\Key;
use Laravel\Prompts\Prompt;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

use function glob;
use function mb_strlen;

#[CoversClass(PublishCommand::class)]
#[CoversClass(BasePublisher::class)]
#[CoversClass(OverwritePolicy::class)]
#[CoversClass(PagesPublisher::class)]
#[CoversClass(PublishablePage::class)]
#[CoversClass(PublishablePages::class)]
class PublishCommandPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        BladePage::setSourceDirectory('_pages');
        $this->withoutDefaultPages();
    }

    protected function tearDown(): void
    {
        app()->forgetInstance(\Illuminate\Filesystem\Filesystem::class);

        PagesPromptsReset::resetFallbacks();
        BladePage::setSourceDirectory('_pages');

        foreach (glob(Hyde::path('_pages/*.blade.php')) as $file) {
            if (File::isDirectory($file)) {
                File::deleteDirectory($file);
            } else {
                File::delete($file);
            }
        }

        if (File::isDirectory(Hyde::path('_pages/company'))) {
            File::deleteDirectory(Hyde::path('_pages/company'));
        }

        if (File::isDirectory(Hyde::path('content'))) {
            File::deleteDirectory(Hyde::path('content'));
        }

        $this->restoreDefaultPages();

        parent::tearDown();
    }

    public function testNamedPagePublishesToItsDefaultTargetNonInteractively()
    {
        $this->artisan('publish --page=welcome --no-interaction')
            ->expectsOutputToContain('Published 1 page to [_pages/index.blade.php]')
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('_pages/index.blade.php'));
        $this->assertSame(
            File::get(Hyde::vendorPath('resources/views/homepages/welcome.blade.php')),
            File::get(Hyde::path('_pages/index.blade.php'))
        );
    }

    public function testUnknownPageNameFailsHelpfully()
    {
        $this->artisan('publish --page=nope --no-interaction')
            ->expectsOutputToContain('The page [nope] does not exist.')
            ->expectsOutputToContain('Available pages: welcome, posts, 404')
            ->assertExitCode(1);

        $this->assertFileDoesNotExist(Hyde::path('_pages/index.blade.php'));
    }

    // The '404' key is a string on the value object but coerces to an int array key: lookup must compare ->key.
    public function testNumericPageKeyIsResolvedByItsStringKey()
    {
        $this->artisan('publish --page=404 --no-interaction')
            ->expectsOutputToContain('Published 1 page to [_pages/404.blade.php]')
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('_pages/404.blade.php'));
    }

    public function testToOverridesTheDefaultTarget()
    {
        $this->artisan('publish --page=posts --to=_pages/index.blade.php --no-interaction')
            ->expectsOutputToContain('Published 1 page to [_pages/index.blade.php]')
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('_pages/index.blade.php'));
        $this->assertFileDoesNotExist(Hyde::path('_pages/posts.blade.php'));
    }

    public function testPageCanBePublishedToAnotherNameWithTo()
    {
        $this->artisan('publish --page=posts --to=_pages/about.blade.php --no-interaction')
            ->expectsOutputToContain('Published 1 page to [_pages/about.blade.php]')
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('_pages/about.blade.php'));
    }

    public function testPageCanBePublishedToNestedCustomTarget()
    {
        $target = '_pages/company/about.blade.php';

        $this->artisan("publish --page=posts --to=$target --no-interaction")
            ->expectsOutputToContain("Published 1 page to [$target]")
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path($target));
        $this->assertSame(
            File::get(Hyde::vendorPath('resources/views/homepages/post-feed.blade.php')),
            File::get(Hyde::path($target))
        );
    }

    public function testDefaultTargetUsesConfiguredBladePageSourceDirectory()
    {
        BladePage::setSourceDirectory('content/pages');

        $this->artisan('publish --page=welcome --no-interaction')
            ->expectsOutputToContain('Published 1 page to [content/pages/index.blade.php]')
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('content/pages/index.blade.php'));
    }

    public function testToPathOutsidePagesDirectoryIsRejected()
    {
        $this->artisan('publish --page=welcome --to=resources/views/foo.blade.php --no-interaction')
            ->expectsOutputToContain('The --to path must be within _pages/ and end in .blade.php, for example _pages/example.blade.php.')
            ->assertExitCode(1);
    }

    public function testToPathWithWrongExtensionIsRejected()
    {
        $this->artisan('publish --page=welcome --to=_pages/index.md --no-interaction')
            ->expectsOutputToContain('The --to path must be within _pages/ and end in .blade.php, for example _pages/example.blade.php.')
            ->assertExitCode(1);
    }

    public function testToPathTraversingOutOfThePagesDirectoryIsRejected()
    {
        // The directory and extension checks both pass here, so only the traversal guard can reject this path.
        $this->artisan('publish --page=welcome --to=_pages/../_pages/index.blade.php --no-interaction')
            ->expectsOutputToContain('The --to path must be within _pages/ and end in .blade.php, for example _pages/example.blade.php.')
            ->assertExitCode(1);

        $this->assertFileDoesNotExist(Hyde::path('_pages/index.blade.php'));
    }

    public function testBarePageWithToIsRejectedBeforeThePickerAndBeatsThePerPageReason()
    {
        $this->artisan('publish --page --to=_pages/error.blade.php')
            ->expectsOutputToContain('--to is only valid when publishing a single page. Use --page=NAME with --to.')
            ->doesntExpectOutputToContain('cannot be published to a custom path')
            ->assertExitCode(1);
    }

    public function testIdenticalPageIsSkippedAsAlreadyCurrent()
    {
        $this->artisan('publish --page=welcome --no-interaction')->assertExitCode(0);

        $this->artisan('publish --page=welcome --no-interaction')
            ->expectsOutputToContain('1 page already up to date and skipped.')
            ->assertExitCode(0);
    }

    public function testDivergentPageIsKeptNonInteractivelyWithoutForce()
    {
        File::put(Hyde::path('_pages/index.blade.php'), 'MODIFIED BY USER');

        $this->artisan('publish --page=welcome --no-interaction')
            ->expectsOutput('1 page differs from the current default and was left unchanged:')
            ->expectsOutputToContain('_pages/index.blade.php')
            ->expectsOutput('Run again with --force to replace it.')
            ->assertExitCode(0);

        $this->assertSame('MODIFIED BY USER', File::get(Hyde::path('_pages/index.blade.php')));
    }

    public function testForceReplacesADivergentPage()
    {
        File::put(Hyde::path('_pages/index.blade.php'), 'MODIFIED BY USER');

        $this->artisan('publish --page=welcome --force --no-interaction')
            ->expectsOutputToContain('Published 1 page to [_pages/index.blade.php]')
            ->assertExitCode(0);

        $this->assertNotSame('MODIFIED BY USER', File::get(Hyde::path('_pages/index.blade.php')));
    }

    public function testPublishFailsWhenDestinationIsADirectory()
    {
        File::makeDirectory(Hyde::path('_pages/index.blade.php'));

        $this->artisan('publish --page=welcome --no-interaction')
            ->expectsOutputToContain('is not a readable file, or the destination is not a file.')
            ->doesntExpectOutputToContain('Published')
            ->assertExitCode(1);

        $this->assertDirectoryExists(Hyde::path('_pages/index.blade.php'));
    }

    public function testPublishingFailsWhenTheBundledStarterTemplateIsMissing()
    {
        $source = Hyde::vendorPath('resources/views/homepages/post-feed.blade.php');
        $backup = $source.'.backup';
        $target = Hyde::path('_pages/posts.blade.php');

        $this->assertTrue(File::move($source, $backup));

        try {
            $this->artisan('publish --page=posts --no-interaction')
                ->expectsOutputToContain("Skipped [$target]: [$source] is not a readable file")
                ->doesntExpectOutputToContain('Published')
                ->assertExitCode(1);

            $this->assertFileDoesNotExist($target);
        } finally {
            File::move($backup, $source);
        }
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

        $this->artisan('publish --page=welcome --no-interaction')
            ->expectsOutputToContain('Error: Failed to copy')
            ->doesntExpectOutputToContain('Published')
            ->assertExitCode(1);

        $this->assertFileDoesNotExist(Hyde::path('_pages/index.blade.php'));
    }

    public function testInteractiveResolutionCanChooseAnAlternativeTarget()
    {
        $this->artisan('publish --page=posts')
            ->expectsQuestion('Where should "Posts feed" be published?', '_pages/index.blade.php')
            ->expectsOutputToContain('Published 1 page to [_pages/index.blade.php]')
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('_pages/index.blade.php'));
        $this->assertFileDoesNotExist(Hyde::path('_pages/posts.blade.php'));
    }

    public function testInteractiveResolutionCanChooseACustomPath()
    {
        $this->artisan('publish --page=posts')
            ->expectsQuestion('Where should "Posts feed" be published?', '__hyde_custom_target__')
            ->expectsQuestion('Enter a Blade page source path', '_pages/custom.blade.php')
            ->expectsOutputToContain('Published 1 page to [_pages/custom.blade.php]')
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('_pages/custom.blade.php'));
    }

    public function testCustomPathFromPromptRepromptsUntilValid()
    {
        $this->skipWhenPromptsAreUnavailable();

        PagesPromptsReset::resetFallbacks();

        $invalidPath = 'somewhere/else.blade.php';

        Prompt::fake([
            Key::DOWN,
            Key::DOWN,
            Key::ENTER,
            $invalidPath,
            Key::ENTER,
            ...array_fill(0, strlen($invalidPath), Key::BACKSPACE),
            '_pages/custom.blade.php',
            Key::ENTER,
        ]);

        $command = $this->app->make(PublishCommand::class);
        $input = new ArrayInput(['--page' => 'posts'], $command->getDefinition());
        $output = new BufferedOutput();
        $command->setLaravel($this->app);
        $command->setInput($input);
        $command->setOutput(new OutputStyle($input, $output));

        $this->assertSame(0, $command->handle());

        $this->assertFileExists(Hyde::path('_pages/custom.blade.php'));
        $this->assertStringContainsString('Published 1 page to [_pages/custom.blade.php]', $output->fetch());
        Prompt::assertStrippedOutputContains('The path must be within _pages/ and end in .blade.php.');
    }

    public function testInteractivePickerPublishesSelectedPages()
    {
        // Welcome has a single sensible destination, so it is not prompted for; it resolves to its default.
        $this->artisan('publish --page')
            ->expectsQuestion('Select pages to publish', ['welcome'])
            ->expectsOutputToContain('Published 1 page to [_pages/index.blade.php]')
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('_pages/index.blade.php'));
    }

    public function testEmptyPageSelectionExitsWithoutPublishing()
    {
        $command = $this->app->make(PublishCommand::class);
        $input = new ArrayInput([], $command->getDefinition());
        $output = new BufferedOutput();
        $command->setLaravel($this->app);
        $command->setInput($input);
        $command->setOutput(new OutputStyle($input, $output));

        $publisher = new class($command) extends PagesPublisher
        {
            protected function selectPages(): ?array
            {
                return [];
            }
        };

        $this->assertSame(0, $publisher->publish());

        $contents = $output->fetch();
        $this->assertStringContainsString('No pages selected; nothing to publish.', $contents);
        $this->assertStringNotContainsString('Published', $contents);

        $this->assertFileDoesNotExist(Hyde::path('_pages/index.blade.php'));
        $this->assertFileDoesNotExist(Hyde::path('_pages/404.blade.php'));
    }

    public function testTwoPagesResolvingToTheSameTargetAreRejectedBeforeWriting()
    {
        // Publishing the posts feed as the homepage is a documented choice, which collides with the welcome
        // page's default. The collision is caught after the destinations resolve but before anything is written.
        $this->artisan('publish --page')
            ->expectsQuestion('Select pages to publish', ['welcome', 'posts'])
            ->expectsQuestion('Where should "Posts feed" be published?', '_pages/index.blade.php')
            ->expectsOutputToContain('Welcome page and Posts feed target _pages/index.blade.php.')
            ->expectsOutputToContain('Pick one, or set --to for each.')
            ->assertExitCode(1);

        $this->assertFileDoesNotExist(Hyde::path('_pages/index.blade.php'));
    }

    public function testCustomTargetWithDuplicateSlashesConflictsWithNormalizedDefaultTarget()
    {
        $this->artisan('publish --page')
            ->expectsQuestion('Select pages to publish', ['welcome', 'posts'])
            ->expectsQuestion('Where should "Posts feed" be published?', '__hyde_custom_target__')
            ->expectsQuestion('Enter a Blade page source path', '_pages//index.blade.php')
            ->expectsOutputToContain('Welcome page and Posts feed target _pages/index.blade.php.')
            ->expectsOutputToContain('Pick one, or set --to for each.')
            ->assertExitCode(1);

        $this->assertFileDoesNotExist(Hyde::path('_pages/index.blade.php'));
    }

    public function testPublishingANamedPageInteractivelyAsksNothing()
    {
        // Welcome resolves to its default destination, and the destination does not exist yet, so there is
        // nothing to ask about: the page is published without a single prompt.
        $this->artisan('publish --page=welcome')
            ->expectsOutputToContain('Published 1 page to [_pages/index.blade.php]')
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('_pages/index.blade.php'));
    }

    public function testPickerPublishesOnlyTheSelected404Page()
    {
        $this->artisan('publish --page')
            ->expectsQuestion('Select pages to publish', ['404'])
            ->expectsOutputToContain('Published 1 page to [_pages/404.blade.php]')
            ->assertExitCode(0);

        $this->assertFileEquals(
            Hyde::vendorPath('resources/views/pages/404.blade.php'),
            Hyde::path('_pages/404.blade.php')
        );
        $this->assertFileDoesNotExist(Hyde::path('_pages/index.blade.php'));
        $this->assertFileDoesNotExist(Hyde::path('_pages/posts.blade.php'));
    }

    /** The prompt truncates a row that does not fit, hiding the end of the description. */
    public function testEveryPickerLabelFitsANarrowTerminal()
    {
        foreach (PublishablePages::all() as $page) {
            $this->assertLessThanOrEqual(50, mb_strlen("$page->label — $page->description"));
        }
    }

    public function testThePagesPickerStartsWithNothingSelected()
    {
        // Submitting the picker without touching it publishes nothing, so a stray Enter cannot write a page.
        $output = $this->runPagesPicker([Key::ENTER]);

        $this->assertStringContainsString('No pages selected; nothing to publish.', $output->fetch());
        $this->assertFileDoesNotExist(Hyde::path('_pages/index.blade.php'));
    }

    public function testTheForceHintNamesOneOfTheKeptPages()
    {
        $this->artisan('publish --page=welcome --no-interaction')->assertExitCode(0);
        $this->artisan('publish --page=404 --no-interaction')->assertExitCode(0);
        File::put(Hyde::path('_pages/index.blade.php'), 'MODIFIED BY USER');
        File::put(Hyde::path('_pages/404.blade.php'), 'ALSO MODIFIED');

        $this->artisan('publish --page')
            ->expectsQuestion('Select pages to publish', ['welcome', '404'])
            ->expectsQuestion('Publish the current defaults over them?', 'keep')
            ->expectsOutput('Run again with --force to replace them all. Use --page=welcome --force for just one.')
            ->assertExitCode(0);

        $this->assertSame('MODIFIED BY USER', File::get(Hyde::path('_pages/index.blade.php')));
    }

    public function testPickerDoesNotOfferAnAllRow()
    {
        // Space+enter selects the first row (welcome), which completes the run without leftover prompts.
        $output = $this->runPagesPicker([Key::SPACE, Key::ENTER]);

        Prompt::assertOutputContains('Select pages to publish');
        Prompt::assertOutputContains('Welcome page — the default landing page');
        Prompt::assertOutputDoesntContain('All pages');
        Prompt::assertOutputDoesntContain('All views');

        // The first offered row is a real page (welcome), not a select-all sentinel, so a single space+enter publishes it.
        $this->assertStringContainsString('Published 1 page to [_pages/index.blade.php]', $output->fetch());
    }

    // A bare --page (no name) needs the picker, which needs an interactive terminal, so non-interactively it fails.
    public function testBarePageWithoutInteractionFailsHelpfully()
    {
        $this->artisan('publish --page --no-interaction')
            ->expectsOutputToContain('No page specified for publishing. Provide one, for example --page=welcome.')
            ->assertExitCode(1);

        $this->assertFileDoesNotExist(Hyde::path('_pages/index.blade.php'));
    }

    public function testInteractiveConflictPromptCanReplaceAPage()
    {
        File::put(Hyde::path('_pages/index.blade.php'), 'MODIFIED BY USER');

        $this->artisan('publish --page=welcome')
            ->expectsQuestion('Publish the current default over it?', 'replace')
            ->expectsOutputToContain('Published 1 page to [_pages/index.blade.php]')
            ->assertExitCode(0);

        $this->assertNotSame('MODIFIED BY USER', File::get(Hyde::path('_pages/index.blade.php')));
    }

    public function testInteractiveConflictPromptCanKeepADivergentPage()
    {
        File::put(Hyde::path('_pages/index.blade.php'), 'MODIFIED BY USER');

        $this->artisan('publish --page=welcome')
            ->expectsQuestion('Publish the current default over it?', 'keep')
            ->expectsOutputToContain('1 page differs from the current default and was left unchanged:')
            ->expectsOutputToContain('_pages/index.blade.php')
            ->expectsOutputToContain('Run again with --force to replace it.')
            ->assertExitCode(0);

        $this->assertSame('MODIFIED BY USER', File::get(Hyde::path('_pages/index.blade.php')));
    }

    public function testInteractiveConflictPromptCanCancelForPages()
    {
        File::put(Hyde::path('_pages/index.blade.php'), 'MODIFIED BY USER');

        $this->artisan('publish --page=welcome')
            ->expectsQuestion('Publish the current default over it?', 'cancel')
            ->expectsOutputToContain('Cancelled. No pages were published.')
            ->assertExitCode(0);

        $this->assertSame('MODIFIED BY USER', File::get(Hyde::path('_pages/index.blade.php')));
    }

    public function testCancellingAfterAPageDestinationErrorFailsWithoutPublishing()
    {
        $target = Hyde::path('_pages/index.blade.php');
        $invalidTarget = Hyde::path('_pages/404.blade.php');
        File::put($target, 'MODIFIED BY USER');
        File::makeDirectory($invalidTarget);

        $this->artisan('publish --page')
            ->expectsQuestion('Select pages to publish', ['welcome', 'posts', '404'])
            ->expectsQuestion('Where should "Posts feed" be published?', '_pages/posts.blade.php')
            ->expectsOutputToContain("Skipped [$invalidTarget]")
            ->expectsQuestion('Publish the current default over it?', 'cancel')
            ->expectsOutputToContain('Cancelled. No pages were published.')
            ->assertExitCode(1);

        $this->assertSame('MODIFIED BY USER', File::get($target));
        $this->assertDirectoryExists($invalidTarget);
        $this->assertFileDoesNotExist(Hyde::path('_pages/posts.blade.php'));
    }

    public function testMixedRunReportsPublishedAlongsideAlreadyCurrentPages()
    {
        $this->artisan('publish --page=welcome --no-interaction')->assertExitCode(0);

        // Welcome is already current and 404 is not published yet, so the run reports both sides.
        $this->artisan('publish --page')
            ->expectsQuestion('Select pages to publish', ['welcome', '404'])
            ->expectsOutputToContain('Published 1 page to [_pages/404.blade.php]')
            ->expectsOutputToContain('1 page already up to date and skipped.')
            ->assertExitCode(0);

        $this->assertFileExists(Hyde::path('_pages/404.blade.php'));
    }

    /** Drive the interactive pages picker with faked keystrokes and return the buffered output. */
    protected function runPagesPicker(array $keys): BufferedOutput
    {
        $this->skipWhenPromptsAreUnavailable();

        // Earlier --no-interaction runs in this class leave Prompt::$shouldFallback stuck true, which would
        // route the picker through the (unrendered) fallback path; reset it so the prompt renders to the fake buffer.
        PagesPromptsReset::resetFallbacks();

        Prompt::fake($keys);

        $command = $this->app->make(PublishCommand::class);
        $input = new ArrayInput(['--page' => null], $command->getDefinition());
        $output = new BufferedOutput();
        $command->setLaravel($this->app);
        $command->setInput($input);
        $command->setOutput(new OutputStyle($input, $output));
        $command->handle();

        return $output;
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

abstract class PagesPromptsReset extends Prompt
{
    // Workaround for https://github.com/laravel/prompts/issues/158
    public static function resetFallbacks(): void
    {
        static::$shouldFallback = false;
    }
}

class PublishCommandPagesCustomPage extends \Hyde\Pages\MarkdownPage
{
    public static string $sourceDirectory = 'content/custom';
    public static string $sourceExtension = '.mdx';
}
