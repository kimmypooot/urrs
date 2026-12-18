<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use RuntimeException;

/** Raised when a package cannot be built or fails verification; the message is technical, for logs. */
final class LegacyExportPackageException extends RuntimeException
{
    /** @var array<int,string> verification findings, when that is what failed */
    public array $details = [];
}
