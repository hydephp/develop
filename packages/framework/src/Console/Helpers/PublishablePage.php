<?php

declare(strict_types=1);

namespace Hyde\Console\Helpers;

/**
 * A starter page that can be published with the `publish --page` command.
 *
 * @internal This class is scoped to the publish command and should not be used elsewhere.
 *
 * @see \Hyde\Console\Helpers\PublishablePages
 */
final class PublishablePage
{
    /**
     * @param  string  $key  The unique identifier for the page (e.g. 'posts').
     * @param  string  $label  The human-readable name shown in pickers (e.g. 'Posts feed').
     * @param  string  $description  A lowercase phrase completing the picker label.
     * @param  string  $source  The framework-relative path to the stub file, resolved via Hyde::vendorPath() when published.
     * @param  string  $defaultTarget  The default project-relative destination (e.g. '_pages/posts.blade.php').
     * @param  array<string, string>  $alternativeTargets  Additional valid destinations, mapping a project-relative path to a human label.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $description,
        public readonly string $source,
        public readonly string $defaultTarget,
        public readonly array $alternativeTargets = [],
    ) {
    }
}
