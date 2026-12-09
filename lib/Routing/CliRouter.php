<?php

declare(strict_types=1);


namespace Therion86\Framework\Routing;

use Therion86\Framework\Cli\Argument;
use Therion86\Framework\DependencyInjection\CliDependencyInjection;
use Therion86\Framework\Exceptions\CommandNotSetException;
use Therion86\Framework\Exceptions\HandlerInterfaceNotFullfilledException;
use Therion86\Framework\Exceptions\HandlerNotFoundException;
use Therion86\Framework\Exceptions\NoRouteRegisteredException;
use Therion86\Framework\Exceptions\ParameterNotSetException;
use Therion86\Framework\Exceptions\ParameterValueInvalidException;
use Therion86\Framework\Exceptions\RouteAlreadyExistsException;
use Therion86\Framework\Exceptions\RouteNotFoundException;
use Therion86\Framework\Interfaces\CliHandlerInterface;

class CliRouter
{
    /**
     * @var Route[]
     */
    private array $routes = [];

    public function __construct(private CliDependencyInjection $di, private Argument $methodParams)
    {
    }

    /**
     * @throws NoRouteRegisteredException
     * @throws CommandNotSetException
     * @throws RouteNotFoundException
     * @throws HandlerNotFoundException
     * @throws HandlerInterfaceNotFullfilledException
     * @throws ParameterNotSetException
     * @throws ParameterValueInvalidException
     */
    public function route(): void
    {
        $routes = $this->getRoutes();
        if (false === $this->methodParams->getMethod()) {
            throw new CommandNotSetException('Mandatory function name was not set');
        }

        if (!isset($routes[$this->methodParams->getMethod()])) {
            throw new RouteNotFoundException('Method ' . $this->methodParams->getMethod() . ' not found');
        }
        $route = $routes[$this->methodParams->getMethod()];
        $handler = $route->handler;
        if (!class_exists($handler)) {
            throw new HandlerNotFoundException('Handler ' . $handler . ' not found on the filesystem!');
        }

        $handler = $this->di->getContainer()->load($handler);
        if (!$handler instanceof CliHandlerInterface) {
            throw new HandlerInterfaceNotFullfilledException('Handler must implement CliHandlerInterface!');
        }

        foreach ($route->parameters as $parameterName => $parameterDescription) {
            if (! $this->methodParams->hasArg($parameterName)) {
                throw new ParameterNotSetException('Parameter ' . $parameterName . ' is mandatory but not set!');
            }
            // A flag without value (e.g. "--name" as last argument) returns null, which would cause
            // a TypeError in preg_match under strict_types, so it is treated as "does not match".
            // The expression is anchored (^...$) so the whole value has to match, not just a part of it
            // (same behavior as the HttpRouter). The non-capturing group (?:...) keeps alternations
            // like "foo|bar" anchored as a whole.
            $parameterValue = $this->methodParams->getArgValue($parameterName);
            if (null === $parameterValue || ! preg_match('#^(?:' . $parameterDescription . ')$#', $parameterValue)) {
                throw new ParameterValueInvalidException('Mandatory value of parameter (' . $parameterName . ') does not match to the expression!');
            }
        }

        $handler->execute($this->methodParams);
    }

    /**
     * @throws RouteAlreadyExistsException
     */
    public function registerCommand(string $commandName, string $handler, array $parameters): void
    {
        $this->registerRoute(new Route($commandName, RouteType::CLI, $parameters, $handler));
    }

    /**
     * @return array<Route>
     * @throws NoRouteRegisteredException
     */
    public function getRoutes(): array
    {
        if (empty($this->routes)) {
            throw new NoRouteRegisteredException('No routes have been registered yet!');
        }
        return $this->routes;
    }

    private function registerRoute(Route $route): void
    {
        if (isset($this->routes[$route->uri])) {
            throw new RouteAlreadyExistsException(
                sprintf('Route %s for method %s already exists!', $route->uri, $route->method->name)
            );
        }
        $this->routes[$route->uri] = $route;
    }
}