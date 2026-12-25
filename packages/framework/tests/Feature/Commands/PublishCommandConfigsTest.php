<?php

declare(strict_types=1);

namespace Hyde\Framework\Testing\Feature\Commands;

use Hyde\Console\Commands\PublishCommand;
use Hyde\Console\Helpers\BasePublisher;
use Hyde\Console\Helpers\ConfigsPublisher;
use Hyde\Hyde;
use Hyde\Testing\TestCase;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\File;
use Laravel\Prompts\Key;
use Laravel\Prompts\Prompt;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

#[CoversClass(PublishCommand::class)]
#[CoversClass(BasePublisher::class)]
#[CoversClass(ConfigsPublisher::class)]
class PublishCommandConfigsTest extends TestCase
{
    protected const FILES = ['hyde.php', 'docs.php', 'markdown.php', 'view.php', 'cache.php', 'commands.php'];

    /** @var array<string, string|null> The project's config files as they were before the test. */
    protected array $backup = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (static::FILES as $file) {
            $path = Hyde::path("config/$file");
            $this->backup[$file] = File::exists($path) ? File::get($path) : null;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->backup as $file => $contents) {
            $path = Hyde::path("config/$file");

            $contents === null ? File::delete($path) : File::put($path, $contents);
        }

        ConfigsPromptReset::resetFallbacks();

        parent::tearDown();
    }

    public function testMissingConfigFilesArePublished()
    {
        $this->deleteConfigFiles();

        $this->artisan('publish --configs --no-interaction')
            ->expectsOutput('Published all 6 config files to [config]')
            ->assertExitCode(0);

        foreach (static::FILES as $file) {
            $this->assertFileExists(Hyde::path("config/$file"));
        }
    }

    public function testAlreadyPublishedConfigFilesAreLeftAlone()
    {
        $this->publishAllConfigFiles();
        File::put(Hyde::path('config/hyde.php'), '<?php // CUSTOMIZED');

        $this->artisan('publish --configs --no-interaction')
            ->expectsOutput('6 config files already published and left alone.')
            ->expectsOutput('Run again with --force to reset them to their defaults.')
            ->assertExitCode(0);

        $this->assertSame('<?php // CUSTOMIZED', File::get(Hyde::path('config/hyde.php')));
    }

    public function testWizardPublishesMissingConfigWithoutReplacingCustomizations()
    {
        $this->publishAllConfigFiles();
        File::put(Hyde::path('config/hyde.php'), '<?php // CUSTOMIZED');
        File::delete(Hyde::path('config/docs.php'));

        $this->artisan('publish')
            ->expectsQuestion('What do you want to publish?', 'configs')
            ->expectsOutputToContain('Published 1 config file to [config/docs.php]')
            ->expectsOutput('5 config files already published and left alone.')
            ->assertExitCode(0);

        $this->assertFileEquals(Hyde::vendorPath('config/docs.php'), Hyde::path('config/docs.php'));
        $this->assertSame('<?php // CUSTOMIZED', File::get(Hyde::path('config/hyde.php')));
    }

    public function testConfigPublishingReportsABlockedDestinationAndStillPublishesOtherFiles()
    {
        $this->publishAllConfigFiles();
        $blocked = Hyde::path('config/docs.php');
        File::delete($blocked, Hyde::path('config/commands.php'));
        File::makeDirectory($blocked);

        try {
            $this->artisan('publish --configs --no-interaction')
                ->expectsOutputToContain('Skipped [config/docs.php]')
                ->expectsOutputToContain('Published 1 config file to [config/commands.php]')
                ->assertExitCode(1);

            $this->assertDirectoryExists($blocked);
            $this->assertFileEquals(Hyde::vendorPath('config/commands.php'), Hyde::path('config/commands.php'));
        } finally {
            File::deleteDirectory($blocked);
        }
    }

    public function testForceResetsEveryConfigFileWithoutPrompting()
    {
        $this->publishAllConfigFiles();
        File::put(Hyde::path('config/hyde.php'), '<?php // CUSTOMIZED');

        $this->artisan('publish --configs --force --no-interaction')
            ->expectsOutput('Published all 6 config files to [config]')
            ->doesntExpectOutputToContain('Run again with --force')
            ->assertExitCode(0);

        $this->assertStringNotContainsString('CUSTOMIZED', File::get(Hyde::path('config/hyde.php')));
    }

    public function testForceAsksWhichConfigFilesToReset()
    {
        $this->publishAllConfigFiles();
        File::put(Hyde::path('config/hyde.php'), '<?php // CUSTOMIZED');
        File::put(Hyde::path('config/docs.php'), '<?php // ALSO CUSTOMIZED');

        $this->artisan('publish --configs --force')
            ->expectsQuestion('Which config files should be reset to their defaults?', ['config/hyde.php'])
            ->expectsOutputToContain('Published 1 config file to [config/hyde.php]')
            ->assertExitCode(0);

        $this->assertStringNotContainsString('CUSTOMIZED', File::get(Hyde::path('config/hyde.php')));
        $this->assertSame('<?php // ALSO CUSTOMIZED', File::get(Hyde::path('config/docs.php')));
    }

    public function testSelectingNoConfigFilesToResetPublishesNothing()
    {
        $this->publishAllConfigFiles();
        File::put(Hyde::path('config/hyde.php'), '<?php // CUSTOMIZED');

        $this->artisan('publish --configs --force')
            ->expectsQuestion('Which config files should be reset to their defaults?', [])
            ->doesntExpectOutputToContain('Published')
            ->assertExitCode(0);

        $this->assertSame('<?php // CUSTOMIZED', File::get(Hyde::path('config/hyde.php')));
    }

    public function testTheResetPickerStartsWithNothingSelected()
    {
        if (windows_os()) {
            $this->markTestSkipped('Laravel Prompts does not render on native Windows.');
        }

        $this->publishAllConfigFiles();
        File::put(Hyde::path('config/hyde.php'), '<?php // CUSTOMIZED');

        $output = $this->runResetPicker([Key::ENTER]);

        // Submitting the picker without touching it resets nothing, so a stray Enter cannot cost you a config file.
        $this->assertStringNotContainsString('Published', $output->fetch());
        $this->assertSame('<?php // CUSTOMIZED', File::get(Hyde::path('config/hyde.php')));
    }

    /**
     * Drive the real reset picker with faked keystrokes, so its own default selection decides the outcome.
     *
     * @param  array<string>  $keys
     */
    protected function runResetPicker(array $keys): BufferedOutput
    {
        ConfigsPromptReset::resetFallbacks();
        Prompt::fake($keys);

        $command = $this->app->make(PublishCommand::class);
        $input = new ArrayInput(['--configs' => true, '--force' => true], $command->getDefinition());
        $output = new BufferedOutput();

        $command->setLaravel($this->app);
        $command->setInput($input);
        $command->setOutput(new OutputStyle($input, $output));
        $command->handle();

        return $output;
    }

    protected function deleteConfigFiles(): void
    {
        foreach (static::FILES as $file) {
            File::delete(Hyde::path("config/$file"));
        }
    }

    protected function publishAllConfigFiles(): void
    {
        $this->artisan('publish --configs --force --no-interaction')->assertExitCode(0);
    }
}

abstract class ConfigsPromptReset extends Prompt
{
    public static function resetFallbacks(): void
    {
        static::$shouldFallback = false;
    }
}
