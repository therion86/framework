<?php

declare(strict_types=1);

namespace Therion86\Test\Routing;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Therion86\Framework\Application;
use Therion86\Framework\DependencyInjection\HttpDependencyInjection;
use Therion86\Framework\Enums\AppType;
use Therion86\Framework\Exceptions\ClassNotRegisteredException;
use Therion86\Framework\Exceptions\HandlerNotFoundException;
use Therion86\Framework\Exceptions\InterfaceNotImplementedException;
use Therion86\Framework\Interfaces\HandlerInterface;
use Therion86\Framework\Interfaces\HttpRequestInterface;
use Therion86\Framework\Interfaces\MiddlewareInterface;
use Therion86\Framework\Interfaces\ResponseInterface;
use Therion86\Framework\Routing\Route;

#[CoversClass(\Therion86\Framework\Routing\HttpRouter::class)]
#[CoversClass(\Therion86\Framework\DependencyInjection\HttpDependencyInjection::class)]
#[CoversClass(\Therion86\Framework\Application::class)]
class HttpRouterMiddlewareTest extends TestCase
{
    protected function setUp(): void
    {
        $_SERVER['REQUEST_URI'] = '/track';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'get';
        $_SERVER['HTTP_HOST'] = 'test';
        CallLog::$calls = [];
    }

    private function createDi(array $middlewares, array $services = []): HttpDependencyInjection
    {
        $di = new HttpDependencyInjection([], $services, $middlewares);
        $di->getContainer()->register(TrackingHandler::class);
        $di->getRouter()->registerGetRoute('/track', TrackingHandler::class, []);
        return $di;
    }

    public function testWithoutMiddlewaresTheHandlerIsExecuted(): void
    {
        $response = $this->createDi([])->getRouter()->route();

        $this->assertSame('handled', $response->getBody());
        $this->assertSame(['build handler', 'execute handler'], CallLog::$calls);
    }

    public function testMiddlewaresRunInConfiguredOrderBeforeTheHandler(): void
    {
        $response = $this->createDi([FirstMiddleware::class, SecondMiddleware::class])->getRouter()->route();

        $this->assertSame('handled', $response->getBody());
        $this->assertSame(
            [
                'build first', 'execute first',
                'build second', 'execute second',
                'build handler', 'execute handler',
            ],
            CallLog::$calls
        );
    }

    public function testAbortingMiddlewareStopsTheChainWithoutBuildingTheRest(): void
    {
        $response = $this->createDi([AbortMiddleware::class, FirstMiddleware::class])->getRouter()->route();

        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame('denied', $response->getBody());
        // neither the following middleware nor the handler were built
        $this->assertSame(['execute abort'], CallLog::$calls);
    }

    public function testResponseOfAMiddlewareIsPassedToTheHandler(): void
    {
        $response = $this->createDi([HeaderMiddleware::class])->getRouter()->route();

        $this->assertSame(['X-Test' => 'middleware'], $response->getHeaders());
        $this->assertSame('handled', $response->getBody());
    }

    public function testMiddlewareGetsTheMatchedRoute(): void
    {
        $this->createDi([RouteRecordingMiddleware::class])->getRouter()->route();

        $this->assertSame('route /track ' . TrackingHandler::class, CallLog::$calls[0] ?? null);
    }

    public function testServicesOverrideTheMiddlewareRegistration(): void
    {
        $response = $this->createDi(
            [ParameterMiddleware::class],
            [ParameterMiddleware::class => ['from services']]
        )->getRouter()->route();

        $this->assertSame(['X-Param' => 'from services'], $response->getHeaders());
    }

    public function testMiddlewareNotImplementingTheInterfaceThrows(): void
    {
        $di = $this->createDi([stdClass::class]);

        $this->expectException(InterfaceNotImplementedException::class);
        $this->expectExceptionMessage('stdClass is registered as middleware but does not implement ' . MiddlewareInterface::class);
        $di->getRouter()->route();
    }

    public function testMissingHandlerClassIsDetectedBeforeMiddlewaresRun(): void
    {
        $_SERVER['REQUEST_URI'] = '/missing';
        $di = new HttpDependencyInjection([], [], [FirstMiddleware::class]);
        $di->getRouter()->registerGetRoute('/missing', 'NotExistingHandler', []);

        try {
            $di->getRouter()->route();
            $this->fail('HandlerNotFoundException expected');
        } catch (HandlerNotFoundException) {
            $this->assertSame([], CallLog::$calls);
        }
    }

    public function testRegisteredMiddlewareCanBeLoadedFromTheContainer(): void
    {
        $di = $this->createDi([FirstMiddleware::class]);

        $this->assertInstanceOf(FirstMiddleware::class, $di->getContainer()->load(FirstMiddleware::class));
    }

    public function testNotListedMiddlewareIsNotRegistered(): void
    {
        $di = $this->createDi([]);

        $this->expectException(ClassNotRegisteredException::class);
        $di->getContainer()->load(FirstMiddleware::class);
    }

    public function testApplicationPassesMiddlewaresToHttpDi(): void
    {
        $di = Application::registerApp(AppType::HTTP, [], [], [FirstMiddleware::class, SecondMiddleware::class]);

        $this->assertInstanceOf(HttpDependencyInjection::class, $di);
        $this->assertSame([FirstMiddleware::class, SecondMiddleware::class], $di->getMiddlewares());
    }
}

class CallLog
{
    public static array $calls = [];
}

class TrackingHandler implements HandlerInterface
{
    public function __construct()
    {
        CallLog::$calls[] = 'build handler';
    }

    public function execute(HttpRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        CallLog::$calls[] = 'execute handler';
        return $response->setBody('handled');
    }
}

class FirstMiddleware implements MiddlewareInterface
{
    public function __construct()
    {
        CallLog::$calls[] = 'build first';
    }

    public function execute(HttpRequestInterface $request, ResponseInterface $response, Route $route): ResponseInterface
    {
        CallLog::$calls[] = 'execute first';
        return $response;
    }
}

class SecondMiddleware implements MiddlewareInterface
{
    public function __construct()
    {
        CallLog::$calls[] = 'build second';
    }

    public function execute(HttpRequestInterface $request, ResponseInterface $response, Route $route): ResponseInterface
    {
        CallLog::$calls[] = 'execute second';
        return $response;
    }
}

class AbortMiddleware implements MiddlewareInterface
{
    public function execute(HttpRequestInterface $request, ResponseInterface $response, Route $route): ResponseInterface
    {
        CallLog::$calls[] = 'execute abort';
        return $response->setStatusCode(401)->setBody('denied');
    }
}

class HeaderMiddleware implements MiddlewareInterface
{
    public function execute(HttpRequestInterface $request, ResponseInterface $response, Route $route): ResponseInterface
    {
        return $response->setHeaders(['X-Test' => 'middleware']);
    }
}

class RouteRecordingMiddleware implements MiddlewareInterface
{
    public function execute(HttpRequestInterface $request, ResponseInterface $response, Route $route): ResponseInterface
    {
        CallLog::$calls[] = 'route ' . $route->uri . ' ' . $route->handler;
        return $response;
    }
}

class ParameterMiddleware implements MiddlewareInterface
{
    public function __construct(private string $headerValue = 'default')
    {
    }

    public function execute(HttpRequestInterface $request, ResponseInterface $response, Route $route): ResponseInterface
    {
        return $response->setHeaders(['X-Param' => $this->headerValue]);
    }
}
