<?php

declare(strict_types=1);

namespace Therion86\Framework\Exceptions;

use Exception;

/**
 * Thrown when a mandatory config file (e.g. config/modules.php) does not exist
 *
 * @codeCoverageIgnore
 */
class ConfigFileNotFoundException extends Exception
{

}
