# Framework

## How to Use

### 1. Install
``composer require therion/framework``

Requires PHP 8.3 or higher.

### 2. Config
You need to add 2 files which return arrays for http:
1. modules.php which returns the classnames of your module factories
2. services.php which returns the services you need (e.g. MysqlService, MongoService etc.), see 7.

You need one additional file which returns an array for cli:
cli-modules.php which returns the classnames of your cli module factories

If one of these files is missing, the entry files (index.php, cli.php) throw a ``ConfigFileNotFoundException``.

### 3. Load Application in your index.php
``$di = Application::registerApp(AppType::HTTP, $loadedModules, $loadedServices);``

``$di = Application::registerApp(AppType::CLI, $loadedCliModules, $loadedServices);``

### 4. Load your routes
```
    $di->getRouter()->route()->send();
```
``route()`` returns the response of your handler, ``send()`` sends it to the client.

The index.php of this repository is a suggestion for error handling: a ``RouteNotFoundException`` becomes a 404, every other error a 500.
Error details are only shown if the environment variable ``APP_DEBUG=1`` is set. Never enable it in production.

### 5. Handler and Modules
Module factories need to implement ``ModuleFactoryInterface``. This interface requests the ``registerRoutes`` function which is needed to register routes :)

Handlers need to implement ``HandlerInterface``. This interface requests the ``execute(HttpRequestInterface $request, ResponseInterface $response): ResponseInterface`` function where the execution code should be inserted.

If a module factory does not implement the interface, an ``InterfaceNotImplementedException`` is thrown.

### 6. Requests and Response
You can add new types of responses and requests, they only need to implement the ``HttpRequestInterface`` or the ``ResponseInterface`` of the framework (see 12.).

Default request is ``HttpRequest::fromGlobals()``, default response is ``HttpResponse``.

### 7. Load Services
Services will be automatically loaded, if they are registered in the services config. The value of each entry decides how it is registered:

```
return [
    // a closure is a factory, it is executed when the service is loaded
    SomeService::class => fn() => SomeService::create(),
    // an array is a list of constructor parameters (see 11.)
    DbService::class => ['localhost', 3306, 'database'],
    // a string maps a label (e.g. an interface) to a class
    SomeInterface::class => SomeImplementation::class,
];
```

Only closures (``fn() => ...`` or ``function () {...}``) are treated as factories. An array is always a parameter list, even if it looks like a callable (e.g. ``[SomeClass::class, 'create']``).

You also can load your Modules with static construction Parameters.

### 8. Register module classes
In your ModuleFactory you can add handler or other classes by adding them onto the DI-Container: ``$this->di->getContainer()->register(ExampleHandler::class)``

If you only fill the first parameter of the register function then in code you have to call the load function with this name. (This means the second param is nullable)

You can decorate the classname. You have to call the register function with a second parameter. The first Parameter now is the Label and the second is the exact className. For example: ``->register(SomeInterface::class, YourClass::class)``. You can now load YourClass by loading the interface: ``->load(SomeInterface::class)``

Dependencies in the constructor are resolved automatically by their type, so every dependency needs to be registered as well. The order of registration does not matter, classes are only built when they are loaded.

Constructor parameters with a union or intersection type (e.g. ``A|B``) can not be resolved automatically. They need a default value, or you register the class with parameters (see 11.) or a callable (see 10.).

### 9. Register Routes
In your ModuleFactory you can register new routes in your function ``registerRoutes``.

You can add new routes by using the public functions of the router:

``registerGetRoute()``

``registerPostRoute()``

``registerPutRoute()``

``registerPatchRoute()``

``registerDeleteRoute()``

First param is the uri like ``/example``

Second param is the Handler you want to call with this route

The last param is an array of your route parameters (``[]`` if there are none):
- if your uri is like ``/example/{id}/something``
- The array needs to look like: ``['id' => '\d+']``
- The key is the name as defined in your route uri and the value is the regular expression for this variable (so you can add anything you want for this variable and it will be available in request as routeParameter: ``$request->getRouteParameter('id')``)

Everything outside of the ``{placeholders}`` is matched literally, so a route like ``/sitemap.xml`` only matches exactly this uri.

Registering the same uri twice for the same method throws a ``RouteAlreadyExistsException``. Routing without any registered route throws a ``NoRouteRegisteredException``.

### 10. Register callables
You can register callables in your di. For example for static inits of classes, like the ::fromGlobals() method of a request (see 12.)

You can just register them by using the ``registerCallable(string $className, callable $callback)`` method of the Container.

You can load the entry by using the ``load(string $className)`` from the container. Note the method executes the callable.
``loadCallable()`` still works but is deprecated, use ``load()`` instead.

### 11. Register classes with static parameters
You can register classes with static parameters for example defaultUserId or something else.

For this you have to hand over parameters in the register function of the DI-Container:
```
    $di->getContainer()->register(YourClass::class, null, ['value1', 'value2']);
```

You can also name your parameter: **_(Not recommended, but possible for complex classes...PERFORMANCE!)_**

```
    $di->getContainer()->register(YourClass::class, null, ['paramName2' => 'value2', 'paramName1' => 'value1']);
```

The DI matches the params to their right position. Named parameters which are not set use their default value or null (if the parameter is nullable), otherwise an exception is thrown.

Parameters can only be registered under the class name itself, not under an interface label.

Note: Registering a class again without parameters keeps the parameters of the earlier registration.

### 12. Register your own request or response class
You can register your own request or response class by adding them to the di. The registered class has to implement ``HttpRequestInterface`` or ``ResponseInterface``, otherwise an ``InterfaceNotImplementedException`` is thrown. There are two ways to add them:

services.php for the whole project:
```
return [
    HttpRequestInterface::class => fn() => YourRequest::fromGlobals(),
    ResponseInterface::class => fn() => new YourResponse(''),
];
```
in a module factory:
```
    $this->di->getContainer()->registerCallable(HttpRequestInterface::class, fn() => YourRequest::fromGlobals());
    $this->di->getContainer()->registerCallable(ResponseInterface::class, fn() => new YourResponse(''));
```

### 13. Using middlewares
The Framework supports using middlewares by replacing the default HttpRouter with your own router object. Register it for ``HttpRouterInterface`` in the di, in this class you can add middlewares by routing.

## AppType:Cli
The cli part is the same as the http part with some changes. You always have the "cli" in the name of your interfaces:
``CliHandlerInterface``, ``CliModuleFactoryInterface``

DI and other Classes are nearly the same. Only difference in handlers, you will not have a return in your execute method. And you don't have a Request but ``Argument`` which is a wrapper class for your ``$argv``

Commands are registered in ``registerCommands`` of your cli module factory:
```
    $router->registerCommand('example', ExampleHandler::class, ['name' => '\w+']);
```
The call looks like ``php cli.php example --name=Peter`` or ``php cli.php example --name Peter``.

The parameters of a command are mandatory and the whole value has to match the expression. Exceptions:
- ``CommandNotSetException`` if no command name is given
- ``RouteNotFoundException`` if the command is not registered
- ``ParameterNotSetException`` if a parameter is missing
- ``ParameterValueInvalidException`` if a value does not match its expression

Optional parameters can be read in your handler with ``$arguments->getArgValue('name', 'default')``.

You can always use the CliFunctions in your CliHandlers, they are injected by default
