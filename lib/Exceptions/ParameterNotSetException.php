<?php

declare(strict_types=1);

namespace Therion86\Framework\Exceptions;

use Exception;

/**
 * Thrown when a mandatory parameter of a cli command was not passed
 *
 * @codeCoverageIgnore
 */
class ParameterNotSetException extends Exception
{

}
