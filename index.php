<?php
declare(strict_types=1);
require_once 'vendor/autoload.php';

use Therion86\Framework\Application;
use Therion86\Framework\DependencyInjection\HttpDependencyInjection;
use Therion86\Framework\Enums\AppType;
use Therion86\Framework\Exceptions\ConfigFileNotFoundException;
use Therion86\Framework\Exceptions\RouteNotFoundException;

try {
    if (! file_exists(__DIR__ . '/config/modules.php')) {
        throw new ConfigFileNotFoundException('The app has no modules.php in folder config');
    }

    if (! file_exists(__DIR__ . '/config/services.php')) {
        throw new ConfigFileNotFoundException('The app has no services.php in folder config');
    }

    if (! file_exists(__DIR__ . '/config/middlewares.php')) {
        throw new ConfigFileNotFoundException('The app has no middlewares.php in folder config');
    }

    $loadedModules = include __DIR__ . '/config/modules.php';
    $loadedServices = include __DIR__ . '/config/services.php';
    $loadedMiddlewares = include __DIR__ . '/config/middlewares.php';

    /** @var HttpDependencyInjection $di */
    $di = Application::registerApp(AppType::HTTP, $loadedModules, $loadedServices, $loadedMiddlewares);
    $di->getRouter()->route()->send();
} catch (RouteNotFoundException) {
    http_response_code(404);
    echo 'Not Found';
} catch (Throwable $exception) {
    // Everything else (including NoRouteRegisteredException, TypeError, ...) is a server-side problem.
    // Details only go to the php error log, never to the client.
    error_log((string) $exception);
    http_response_code(500);
    echo 'Internal Server Error';
}
