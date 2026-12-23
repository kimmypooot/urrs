<?php

namespace App\Exceptions;

use RuntimeException;

/** Reports already count this receipt, and the person has not yet said to change it anyway. */
class ReceiptReported extends RuntimeException
{
    /** @param list<string> $reports as ReportedReceipt::reports() names them */
    public function __construct(array $reports)
    {
        parent::__construct(implode('; ', $reports));
    }
}
