<?php

namespace App\Exceptions;

use RuntimeException;

/** A restore that may not start; the message is written for the person. */
class RestoreRefused extends RuntimeException {}
