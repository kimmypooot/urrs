<?php

namespace App\Exceptions;

use RuntimeException;

/** A print request the rules do not allow. `reason` tells the page what to do next; the message is for the person. */
class OrPrintRefused extends RuntimeException
{
    /** @param array<string, mixed> $history */
    public function __construct(public readonly string $reason, string $message, public readonly array $history = [])
    {
        parent::__construct($message);
    }
}
