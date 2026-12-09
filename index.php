<?php
declare(strict_types=1);
require_once 'vendor/autoload.php';

use Therion86\Framework\Application;
use Therion86\Framework\DependencyInjection\HttpDependencyInjection;
use Therion86\Framework\Enums\AppType;
use Therion86\Framework\Exceptions\ConfigFileNotFoundException;
use Therion86\Framework\Exceptions\RouteNotFoundException;

// Set APP_DEBUG=1 in the server environment (e.g. docker-compose) to see error details.
// Never enable it in production: messages and traces can contain internal information.
$debug = filter_var(getenv('APP_DEBUG') ?: false, FILTER_VALIDATE_BOOL);

try {
    if (! file_exists(__DIR__ . '/config/modules.php')) {
        throw new ConfigFileNotFoundException('The app has no modules.php in folder config');
    }

    if (! file_exists(__DIR__ . '/config/services.php')) {
        throw new ConfigFileNotFoundException('The app has no services.php in folder config');
    }

    $loadedModules = include __DIR__ . '/config/modules.php';
    $loadedServices = include __DIR__ . '/config/services.php';

    /** @var HttpDependencyInjection $di */
    $di = Application::registerApp(AppType::HTTP, $loadedModules, $loadedServices);
    $di->getRouter()->route()->send();
} catch (RouteNotFoundException $exception) {
    http_response_code(404);
    echo $debug ? '<pre>' . htmlspecialchars((string) $exception) . '</pre>' : 'Not Found';
} catch (Throwable $exception) {
    // Everything else (including NoRouteRegisteredException, TypeError, ...) is a server-side problem.
    http_response_code(500);
    echo $debug ? '<pre>' . htmlspecialchars((string) $exception) . '</pre>' : 'Internal Server Error';
}
