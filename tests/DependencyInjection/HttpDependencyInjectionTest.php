<?php

declare(strict_types=1);


namespace Therion86\Test\DependencyInjection;

use PHPUnit\Framework\Attributes\CoversClass;
use Therion86\App\Http\Example\Factory;
use Therion86\App\Http\Example\Handler\ExampleHandler;
use Therion86\Framework\DependencyInjection\HttpDependencyInjection;
use Therion86\Framework\Exceptions\InterfaceNotImplementedException;
use Therion86\Framework\Interfaces\HttpRequestInterface;
use Therion86\Framework\Interfaces\ResponseInterface;
use Therion86\Framework\Request\HttpRequest;
use PHPUnit\Framework\TestCase;
use stdClass;
use Therion86\Framework\Response\HttpResponse;

#[CoversClass(\Therion86\Framework\DependencyInjection\HttpDependencyInjection::class)]
#[CoversClass(\Therion86\Framework\DependencyInjection\DependencyInjection::class)]
class HttpDependencyInjectionTest extends TestCase
{

    public function testDiWasConstructed(): void
    {
        $_SERVER['REQUEST_URI'] = 'test?test=1';
        $_SERVER['SCRIPT_NAME'] = 'test';
        $_SERVER['REQUEST_METHOD'] = 'get';
        $di = new HttpDependencyInjection([], []);

        $this->assertInstanceOf(HttpDependencyInjection::class, $di);
    }

    public function testModulesWhereAddedToContainer(): void
    {
        $_SERVER['REQUEST_URI'] = '/1';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'get';
        $_SERVER['HTTP_HOST'] = 'test';

        $di = new HttpDependencyInjection([Factory::class], []);
        $di->getRouter()->route();

        $this->assertInstanceOf(
            ExampleHandler::class,
            $di->getContainer()->load(ExampleHandler::class)
        );
    }

    public function testModulesFailedAddingToContainer(): void
    {
        $this->expectException(InterfaceNotImplementedException::class);
        $this->expectExceptionMessage('Provided module factory must implement ModuleFactoryInterface');
        $di = new HttpDependencyInjection([\Therion86\App\Cli\Example\Factory::class], []);
    }

    public function testCallableServicesWhereAddedToContainer(): void
    {
        $_SERVER['REQUEST_URI'] = '/1';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'get';
        $di = new HttpDependencyInjection([], [HttpRequest::class => fn() => new stdClass()]);

        $this->assertInstanceOf(
            stdClass::class,
            $di->getContainer()->loadCallable(HttpRequest::class)
        );
    }

    public function testServicesWhereAddedToContainerWithParams(): void
    {
        $_SERVER['REQUEST_URI'] = '/1';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'get';
        $di = new HttpDependencyInjection([], [HttpResponse::class => ['', 200, []]]);

        $this->assertInstanceOf(
            HttpResponse::class,
            $di->getContainer()->load(HttpResponse::class)
        );
    }

    public function testGenerateResponseFails(): void
    {
        $_SERVER['REQUEST_URI'] = '/1';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'get';
        $di = new HttpDependencyInjection([], [HttpRequest::class => ['', '', [], [], '']]);

        $di->getContainer()->registerCallable(ResponseInterface::class, fn() => new \stdClass());

        $this->expectException(InterfaceNotImplementedException::class);
        $this->expectExceptionMessage('stdClass is registered for ' . ResponseInterface::class . ' but does not implement it');
        $response = $di->generateResponse('');
    }

    public function testGenerateResponseDoesNotHideErrorsOfRegisteredResponse(): void
    {
        $_SERVER['REQUEST_URI'] = '/1';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'get';
        $di = new HttpDependencyInjection([], []);

        $di->getContainer()->registerCallable(
            ResponseInterface::class,
            fn() => throw new \RuntimeException('Response factory failed')
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Response factory failed');
        $di->generateResponse('');
    }

    public function testGenerateResponseFallsBackIfNothingIsRegistered(): void
    {
        $_SERVER['REQUEST_URI'] = '/1';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'get';
        $di = new HttpDependencyInjection([], []);

        $response = $di->generateResponse('body', 201);
        $this->assertInstanceOf(HttpResponse::class, $response);
        $this->assertSame('body', $response->getBody());
        $this->assertSame(201, $response->getStatusCode());
    }

    public function testGetRequestFails(): void
    {
        $_SERVER['REQUEST_URI'] = '/1';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'get';
        $di = new HttpDependencyInjection([], [HttpRequest::class => ['', '', [], [], '']]);

        $di->getContainer()->registerCallable(HttpRequestInterface::class, fn() => new \stdClass());

        $this->expectException(InterfaceNotImplementedException::class);
        $this->expectExceptionMessage('stdClass is registered for ' . HttpRequestInterface::class . ' but does not implement it');
        $di->getRequest('');
    }

    public function testGetRequestDoesNotHideErrorsOfRegisteredRequest(): void
    {
        $_SERVER['REQUEST_URI'] = '/1';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'get';
        $di = new HttpDependencyInjection([], []);

        $di->getContainer()->registerCallable(
            HttpRequestInterface::class,
            fn() => throw new \RuntimeException('Request factory failed')
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Request factory failed');
        $di->getRequest();
    }

    public function testGetRequestFallsBackIfNothingIsRegistered(): void
    {
        $_SERVER['REQUEST_URI'] = '/1';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'get';
        $_SERVER['HTTP_HOST'] = 'test';
        $di = new HttpDependencyInjection([], []);

        $this->assertInstanceOf(HttpRequest::class, $di->getRequest());
    }

    public function testServiceParameterListLookingLikeCallableIsNotCalled(): void
    {
        $_SERVER['REQUEST_URI'] = '/1';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'get';
        // [class, static method] is a valid callable, but in services.php an array is a parameter list
        $di = new HttpDependencyInjection([], [TestTwoStrings::class => [TestStaticFactory::class, 'create']]);

        $object = $di->getContainer()->load(TestTwoStrings::class);
        $this->assertInstanceOf(TestTwoStrings::class, $object);
        $this->assertSame(TestStaticFactory::class, $object->first);
        $this->assertSame('create', $object->second);
    }

    public function testServicesWhereAddedToContainerAsClassName(): void
    {
        $_SERVER['REQUEST_URI'] = '/1';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'get';
        $di = new HttpDependencyInjection([], [TestInterface::class => TestClass::class]);

        $this->assertInstanceOf(
            TestClass::class,
            $di->getContainer()->load(TestInterface::class)
        );
    }
}
class TestClass implements TestInterface {
    public function testFunction(): void {

    }
}

interface TestInterface {
    public function testFunction(): void;
}

class TestTwoStrings {
    public function __construct(public string $first, public string $second)
    {
    }
}

class TestStaticFactory {
    public static function create(): stdClass
    {
        return new stdClass();
    }
}
