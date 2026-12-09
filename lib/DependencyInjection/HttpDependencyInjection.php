<?php

declare(strict_types=1);

namespace Therion86\Framework\DependencyInjection;

use Closure;
use Exception;
use Therion86\Framework\Exceptions\ClassNotRegisteredException;
use Therion86\Framework\Exceptions\ConstructorParameterTypeNotFoundException;
use Therion86\Framework\Exceptions\InterfaceNotImplementedException;
use Therion86\Framework\Interfaces\HttpRequestInterface;
use Therion86\Framework\Interfaces\ModuleFactoryInterface;
use Therion86\Framework\Interfaces\ResponseInterface;
use Therion86\Framework\Interfaces\HttpRouterInterface;
use Therion86\Framework\Request\HttpRequest;
use Therion86\Framework\Response\HttpResponse;
use Therion86\Framework\Routing\HttpRouter;

class HttpDependencyInjection extends DependencyInjection
{
    private ?HttpRouterInterface $router = null;

    /**
     * @var string[] class names of the middlewares in execution order
     */
    private array $middlewares;

    public function __construct(array $loadedModules, array $loadedServices, array $loadedMiddlewares = [])
    {
        parent::__construct();
        // Middlewares are registered before the services, so an entry in services.php
        // (e.g. with parameters or a closure) overrides this plain registration.
        foreach ($loadedMiddlewares as $middleware) {
            $this->getContainer()->register($middleware);
        }
        $this->middlewares = array_values($loadedMiddlewares);
        foreach ($loadedServices as $dependencyLabel => $registeredValue) {
            // Only closures (fn() => ...) are factories, arrays are always constructor parameters
            if ($registeredValue instanceof Closure) {
                $this->getContainer()->registerCallable($dependencyLabel, $registeredValue);
                continue;
            }
            if (is_array($registeredValue)) {
                $this->getContainer()->register($dependencyLabel, $dependencyLabel, $registeredValue);
                continue;
            }
            $this->getContainer()->register($dependencyLabel, $registeredValue);
        }
        foreach ($loadedModules as $loadedModule) {
            $moduleFactory = new $loadedModule($this);
            if (!$moduleFactory instanceof ModuleFactoryInterface) {
                throw new InterfaceNotImplementedException('Provided module factory must implement ModuleFactoryInterface');
            }
            $moduleFactory->registerRoutes($this->getRouter());
        }
    }

    /**
     * @return string[] class names of the middlewares in execution order, as given in middlewares.php
     */
    public function getMiddlewares(): array
    {
        return $this->middlewares;
    }

    /**
     * If no Router is registered in di the fallback is used
     *
     * @return HttpRouterInterface
     * @throws ConstructorParameterTypeNotFoundException
     * @throws \ReflectionException
     */
    public function getRouter(): HttpRouterInterface
    {
        if (null !== $this->router) {
            return $this->router;
        }
        try {
            return $this->router = $this->getContainer()->load(HttpRouterInterface::class);
        } catch (ClassNotRegisteredException) {
            return $this->router = new HttpRouter($this);
        }
    }

    /**
     * Uses the response registered for ResponseInterface, falls back to HttpResponse if none is registered.
     * Errors while building a registered response are not caught.
     *
     * @throws InterfaceNotImplementedException
     * @throws Exception
     */
    public function generateResponse(string $body = '', int $statusCode = 200, array $headers = []): ResponseInterface
    {
        try {
            $response = $this->getContainer()->load(ResponseInterface::class);
        } catch (ClassNotRegisteredException) {
            $response = new HttpResponse('');
        }

        if (!$response instanceof ResponseInterface) {
            throw new InterfaceNotImplementedException(
                get_debug_type($response) . ' is registered for ' . ResponseInterface::class . ' but does not implement it'
            );
        }

        $response->setBody($body);
        $response->setStatusCode($statusCode);
        $response->setHeaders($headers);
        return $response;
    }

    /**
     * Uses the request registered for HttpRequestInterface, falls back to HttpRequest::fromGlobals() if none is
     * registered. Errors while building a registered request are not caught.
     *
     * @throws InterfaceNotImplementedException
     * @throws Exception
     */
    public function getRequest(): HttpRequestInterface
    {
        try {
            $request = $this->getContainer()->load(HttpRequestInterface::class);
        } catch (ClassNotRegisteredException) {
            // Default use HttpRequest if no request was set in di container
            $request = HttpRequest::fromGlobals();
        }
        if (!$request instanceof HttpRequestInterface) {
            throw new InterfaceNotImplementedException(
                get_debug_type($request) . ' is registered for ' . HttpRequestInterface::class . ' but does not implement it'
            );
        }
        return $request;
    }
}