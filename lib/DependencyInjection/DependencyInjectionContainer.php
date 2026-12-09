<?php

declare(strict_types=1);

namespace Therion86\Framework\DependencyInjection;

use JetBrains\PhpStorm\Deprecated;
use Therion86\Framework\Exceptions\ClassNotRegisteredException;
use Therion86\Framework\Exceptions\ConstructorParameterTypeNotFoundException;
use Closure;
use ReflectionClass;
use ReflectionException;
use ReflectionNamedType;

class DependencyInjectionContainer
{

    public function __construct(private readonly DependencyInjection $dependencyInjection)
    {
    }

    private array $container = [];
    private array $parameters = [];
    private array $statics = [];

    public function register(string $classLabel, ?string $className = null, array $parameters = []): void
    {
        $this->container[$classLabel] = $className ?? $classLabel;
        if (!empty($parameters)) {
            $this->parameters[$classLabel] = $parameters;
        }
    }

    public function registerCallable(string $className, callable $callable): void
    {
        // Every callable (closure, "Class::method", [Class, 'method'], function name) is stored as Closure,
        // so load() can tell factories and class names apart reliably (see instanceof Closure in load())
        $this->container[$className] = $callable(...);
    }

    /**
     * @template T
     * @param class-string<T> $className
     * @return T|null
     * @throws ReflectionException
     * @throws ClassNotRegisteredException
     * @throws ConstructorParameterTypeNotFoundException
     */
    public function load(string $className): ?object
    {
        if (in_array($className, [DependencyInjection::class, HttpDependencyInjection::class, CliDependencyInjection::class])) {
            $di = $this->dependencyInjection;
            /** @var T $di */
            return $di;
        }
        if (!isset($this->container[$className])) {
            throw new ClassNotRegisteredException('Class ' . $className . ' was not registered');
        }
        // Not is_callable(): a registered class name like "Date" would be treated as the function date()
        if ($this->container[$className] instanceof Closure) {
            return $this->container[$className]();
        }
        if (isset($this->parameters[$className])) {
            return $this->getObjectWithParameters($className);
        }
        return $this->getDependenciesByReflection($className);
    }

    /**
     * @deprecated use load() instead
     * @template T
     * @param class-string<T> $className
     * @return T|null
     * @throws ReflectionException
     * @throws ClassNotRegisteredException
     * @throws ConstructorParameterTypeNotFoundException
     */
    #[Deprecated(reason: 'Use load() instead')]public function loadCallable(string $className): object
    {
        return $this->load($className);
    }


    /**
     * @throws ClassNotRegisteredException
     * @throws ConstructorParameterTypeNotFoundException
     * @throws ReflectionException
     */
    private function getDependenciesByReflection(string $className): ?object
    {
        $dependencies = [];
        $refClass = new ReflectionClass($this->container[$className]);
        if (null === $constructor = $refClass->getConstructor()) {
            return new $this->container[$className]();
        }
        $params = $constructor->getParameters();
        foreach ($params as $param) {
            $type = $param->getType();
            if (null !== $type && !$type instanceof ReflectionNamedType) {
                // Union (A|B) / intersection (A&B) types: the container cannot decide which class to inject,
                // so the default value is used if one is given, otherwise a clear exception is thrown
                if (!$param->isDefaultValueAvailable()) {
                    throw new ConstructorParameterTypeNotFoundException(
                        'Parameter $' . $param->getName() . ' of class ' . $className . ' has a union or intersection type '
                        . 'without default value. Register the class with parameters or a callable instead.'
                    );
                }
                $dependencies[] = $param->getDefaultValue();
                continue;
            }
            if (null === $type) {
                if (!$param->isDefaultValueAvailable()) {
                    throw new ConstructorParameterTypeNotFoundException(
                        'Could not resolve parameter type of the constructor in class . ' . $className
                    );
                }
                $dependencies[] = $param->getDefaultValue();
            } else {
                if ($type->isBuiltin()) {
                    if (!$param->isDefaultValueAvailable()) {
                        throw new ConstructorParameterTypeNotFoundException(
                            'Default value must be Set for string, int etc. ' . $className
                        );
                    } else {
                        $dependencies[] = $param->getDefaultValue();
                    }
                } else {
                    $dependencies[] = $this->load($type->getName());
                }
            }
        }
        return $refClass->newInstanceArgs($dependencies);
    }

    /**
     * @template T
     * @param class-string<T> $className
     * @return T|null
     * @throws ReflectionException
     */
    private function getObjectWithParameters(string $className)
    {
        $parameters = $this->parameters[$className];
        $ref = new ReflectionClass($className);
        if (!$ref->isInstantiable()) {
            // Interfaces, abstract classes etc. cannot be built, classes with parameters
            // have to be registered under their own (instantiable) class name
            throw new ReflectionException(
                'Class ' . $className . ' is not instantiable (interface/abstract class?). '
                . 'Register classes with parameters under their class name.'
            );
        }
        if ($this->numericParameters($parameters)) {
            return $ref->newInstanceArgs($this->parameters[$className]);
        }
        $constructor = $ref->getConstructor();

        if (null === $constructor) {
            throw new ReflectionException('Class has no defined constructor but has construction parameters defined!');
        }
        $constParams = $constructor->getParameters();

        $constructorParamNames = array_map(static fn($parameter) => $parameter->getName(), $constParams);
        if (array_diff_key($parameters, array_flip($constructorParamNames)) !== []) {
            throw new ReflectionException('Parameters are not equal to the parameters wanted in constructor, maybe naming?');
        }

        $sortedConstructionParams = [];
        foreach ($constParams as $parameterOrder => $parameter) {
            if (array_key_exists($parameter->getName(), $parameters)) {
                $sortedConstructionParams[$parameterOrder] = $parameters[$parameter->getName()];
                continue;
            }
            if ($parameter->isOptional() && $parameter->isDefaultValueAvailable()) {
                $sortedConstructionParams[$parameterOrder] = $parameter->getDefaultValue();
                continue;
            }

            if ($parameter->allowsNull()) {
                $sortedConstructionParams[$parameterOrder] = null;
                continue;
            }
            throw new ReflectionException(
                'Mandatory parameter ' . $parameter->getName() . ' of class ' . $className . ' was not set!'
            );
        }
        return $ref->newInstanceArgs($sortedConstructionParams);
    }

    /**
     * @param string[] $array
     * @return bool
     */
    private function numericParameters(array $array): bool
    {
        return array_values($array) === $array;
    }
}