<?php

declare(strict_types=1);

namespace Therion86\Framework\Exceptions;

use Exception;

/**
 * Thrown when the cli is called without a command name
 *
 * @codeCoverageIgnore
 */
class CommandNotSetException extends Exception
{

}
