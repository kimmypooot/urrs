<?php

namespace App\Exceptions;

use RuntimeException;

/** An action on a receipt that the rules do not allow. The message is written for the person to read. */
class OrRefused extends RuntimeException {}
