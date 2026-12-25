<?php

declare(strict_types=1);

namespace Hyde\Console\Helpers;

/**
 * What to do with the files that the overwrite policy blocked because they differ from the current defaults.
 *
 * @internal This enum is scoped to the publish command flows and should not be used elsewhere.
 */
enum BlockedFilesChoice
{
    case Replace;

    case Keep;

    case Cancel;
}
