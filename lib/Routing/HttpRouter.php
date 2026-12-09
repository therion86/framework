<?php

declare(strict_types=1);

namespace Therion86\Framework\Routing;

use Therion86\Framework\DependencyInjection\HttpDependencyInjection;
use Therion86\Framework\Exceptions\ClassNotRegisteredException;
use Therion86\Framework\Exceptions\ConstructorParameterTypeNotFoundException;
use Therion86\Framework\Exceptions\HandlerInterfaceNotFullfilledException;
use Therion86\Framework\Exceptions\HandlerNotFoundException;
use Therion86\Framework\Exceptions\InterfaceNotImplementedException;
use Therion86\Framework\Exceptions\NoRouteRegisteredException;
use Therion86\Framework\Exceptions\RouteAlreadyExistsException;
use Therion86\Framework\Exceptions\RouteNotFoundException;
use Therion86\Framework\Interfaces\HandlerInterface;
use Therion86\Framework\Interfaces\HttpRequestInterface;
use Therion86\Framework\Interfaces\MiddlewareInterface;
use Therion86\Framework\Interfaces\ResponseInterface;
use ReflectionException;
use Therion86\Framework\Interfaces\HttpRouterInterface;

class HttpRouter implements HttpRouterInterface
{
    private string $requestUri;
    private string $requestPath;
    private string $basePath;
    /**
     * @var array<array<Route>>
     */
    private array $routes = [];

    private string $requestType;

    public function __construct(private HttpDependencyInjection $di)
    {
        $this->requestUri = $_SERVER['REQUEST_URI'];
        $this->basePath = str_replace('/index.php', '', $_SERVER['SCRIPT_NAME']);
        $requestPath = str_replace($this->basePath, '', $this->requestUri);
        $this->requestPath = strtok($requestPath, '?');
        $this->requestType = strtoupper($_SERVER['REQUEST_METHOD']);
    }

    /**
     * @return ResponseInterface
     * @throws NoRouteRegisteredException
     * @throws HandlerInterfaceNotFullfilledException
     * @throws HandlerNotFoundException
     * @throws RouteNotFoundException
     * @throws InterfaceNotImplementedException
     * @throws ReflectionException
     * @throws ClassNotRegisteredException
     * @throws ConstructorParameterTypeNotFoundException
     * @throws \Exception
     */
    public function route(): ResponseInterface
    {
        [$route, $routeParameters] = $this->matchRoute();
        // Only checks the class name, the handler itself is built after the middlewares
        if (!class_exists($route->handler)) {
            throw new HandlerNotFoundException('Handler ' . $route->handler . ' not found on the filesystem!');
        }

        return $this->dispatch(
            $route,
            $this->di->getRequest()->setRouteParameters($routeParameters),
            $this->di->generateResponse()
        );
    }

    /**
     * Runs the middlewares in the order of middlewares.php and afterwards the handler.
     * Each middleware is only built when it is its turn. If a middleware returns a status code other than 200,
     * its response is returned and neither the following middlewares nor the handler are built.
     *
     * @throws InterfaceNotImplementedException
     * @throws HandlerInterfaceNotFullfilledException
     * @throws ReflectionException
     * @throws ClassNotRegisteredException
     * @throws ConstructorParameterTypeNotFoundException
     * @throws \Exception
     */
    protected function dispatch(Route $route, HttpRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        foreach ($this->di->getMiddlewares() as $middlewareClass) {
            $middleware = $this->di->getContainer()->load($middlewareClass);
            if (!$middleware instanceof MiddlewareInterface) {
                throw new InterfaceNotImplementedException(
                    get_debug_type($middleware) . ' is registered as middleware but does not implement ' . MiddlewareInterface::class
                );
            }
            $response = $middleware->execute($request, $response, $route);
            if (200 !== $response->getStatusCode()) {
                return $response;
            }
        }

        return $this->loadHandler($route)->execute($request, $response);
    }

    /**
     * @throws HandlerInterfaceNotFullfilledException
     * @throws ReflectionException
     * @throws ClassNotRegisteredException
     * @throws ConstructorParameterTypeNotFoundException
     */
    protected function loadHandler(Route $route): HandlerInterface
    {
        $handler = $this->di->getContainer()->load($route->handler);
        if (!$handler instanceof HandlerInterface) {
            throw new HandlerInterfaceNotFullfilledException('Handler must implement HandlerInterface!');
        }
        return $handler;
    }

    /**
     * @return array{0: Route, 1: array} the matched route and its parameters
     * @throws NoRouteRegisteredException
     * @throws RouteNotFoundException
     */
    protected function matchRoute(): array
    {
        $routes = $this->getRoutes();
        if (!isset($routes[$this->requestType])) {
            throw new RouteNotFoundException('Route for uri ' . $this->requestUri . ' not found!');
        }
        $route = null;
        $routeParameters = [];
        foreach ($routes[$this->requestType] as $route) {
            // Static parts of the route are plain text: escape them first,
            // so e.g. the "." in "/sitemap.xml" only matches a dot. Afterwards the (escaped)
            // placeholders "{name}" are replaced by named groups with their regular expression.
            $routeUri = preg_quote($route->uri, '#');
            foreach ($route->parameters as $parameterName => $parameterExpression) {
                $routeUri = str_replace(
                    preg_quote('{' . $parameterName . '}', '#'),
                    '(?<' . $parameterName . '>' . $parameterExpression . ')',
                    $routeUri
                );
            }
            if (!preg_match('#^' . $routeUri . '$#', $this->requestPath, $routeParameters)) {
                $route = null;
                continue;
            }
            break;
        }
        if (null === $route) {
            throw new RouteNotFoundException('Route for uri ' . $this->requestUri . ' not found!');
        }

        return [$route, $routeParameters];
    }

    private function registerRoute(Route $route): void
    {
        if (isset($this->routes[$route->method->name][$route->uri])) {
            throw new RouteAlreadyExistsException(
                sprintf('Route %s for method %s already exists!', $route->uri, $route->method->name)
            );
        }
        $this->routes[$route->method->name][$route->uri] = $route;
    }

    public function registerGetRoute(string $routeUri, string $handler, array $parameters): self
    {
        $route = new Route($routeUri, RouteType::GET, $parameters, $handler);
        $this->registerRoute($route);
        return $this;
    }

    public function registerPostRoute(string $routeUri, string $handler, array $parameters): self
    {
        $route = new Route($routeUri, RouteType::POST, $parameters, $handler);
        $this->registerRoute($route);
        return $this;
    }

    public function registerPutRoute(string $routeUri, string $handler, array $parameters): self
    {
        $route = new Route($routeUri, RouteType::PUT, $parameters, $handler);
        $this->registerRoute($route);
        return $this;
    }

    public function registerPatchRoute(string $routeUri, string $handler, array $parameters): self
    {
        $route = new Route($routeUri, RouteType::PATCH, $parameters, $handler);
        $this->registerRoute($route);
        return $this;
    }

    public function registerDeleteRoute(string $routeUri, string $handler, array $parameters): self
    {
        $route = new Route($routeUri, RouteType::DELETE, $parameters, $handler);
        $this->registerRoute($route);
        return $this;
    }

    /**
     * @return array<array<Route>>
     * @throws NoRouteRegisteredException
     */
    public function getRoutes(): array
    {
        if (empty($this->routes)) {
            throw new NoRouteRegisteredException('No routes have been registered yet!');
        }
        return $this->routes;
    }
}
