<?php

declare(strict_types=1);

namespace Hyde\Console\Helpers;

/**
 * The action the {@see \Hyde\Console\Helpers\OverwritePolicy} decides to take when a source file is
 * about to be published to a destination path.
 *
 * @internal This enum is scoped to the publish command and should not be used elsewhere.
 */
enum OverwriteAction: string
{
    /** The destination does not exist yet, so the source can be copied freely. */
    case Copy = 'copy';

    /** The destination already matches the source, so there is nothing to do. */
    case Skip = 'skip';

    /** The destination exists and differs from the source, so it is not replaced without --force. */
    case Blocked = 'blocked';

    /** The source or destination state is invalid, so this item should be skipped with an error. */
    case Error = 'error';
}
