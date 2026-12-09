<?php

declare(strict_types=1);


namespace Therion86\Test\DependencyInjection;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Therion86\Framework\DependencyInjection\DependencyInjectionContainer;
use Therion86\Framework\DependencyInjection\HttpDependencyInjection;
use Therion86\Framework\Exceptions\ClassNotRegisteredException;
use Therion86\Framework\Exceptions\ConstructorParameterTypeNotFoundException;
use Therion86\Framework\Request\HttpRequest;
use PHPUnit\Framework\TestCase;
use Therion86\Framework\Response\HttpResponse;

#[CoversClass(\Therion86\Framework\DependencyInjection\DependencyInjectionContainer::class)]
class DependencyInceptionContainerTest extends TestCase
{

    public function testRegister(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->register(\stdClass::class);

        $this->assertInstanceOf(\stdClass::class, $dic->load(\stdClass::class));
    }

    public function testRegisterWithParams(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->register(HttpResponse::class, HttpResponse::class, ['', 200, []]);

        $this->assertInstanceOf(HttpResponse::class, $dic->load(HttpResponse::class));
    }


    public function testRegisterCallable(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->registerCallable(\stdClass::class, fn() => new \stdClass());

        $this->assertInstanceOf(\stdClass::class, $dic->loadCallable(\stdClass::class));
    }


    public function testLoadClassNotRegistered(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);

        $this->expectException(ClassNotRegisteredException::class);
        $dic->load(\stdClass::class);
    }

    public function testLoadCallableClassNotRegistered(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);

        $this->expectException(ClassNotRegisteredException::class);
        $dic->loadCallable(\stdClass::class);
    }

    public function testConstructorParameterTypeNotFoundException(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->register(TestCaseNoType::class);

        $this->expectException(ConstructorParameterTypeNotFoundException::class);
        $dic->load(TestCaseNoType::class);
    }

    public function testGetDependenciesByReflectionWithType(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->register(TestCaseType::class);

        $this->assertInstanceOf(TestCaseType::class, $dic->load(TestCaseType::class));
    }

    public function testGetDependenciesByReflectionWithSubclass(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->register(TestCaseType::class);

        $dic->register(TestCaseSubClass::class);


        $this->assertInstanceOf(TestCaseSubClass::class, $dic->load(TestCaseSubClass::class));
    }

    public function testRegisterClassWithArguments(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->register(TestCaseType::class, null, ['value' => 'string']);

        $this->assertInstanceOf(TestCaseType::class, $dic->load(TestCaseType::class));
    }

    public function testNamedParameterIsNotOverwrittenByDefault(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->register(TestCaseNamedParams::class, null, ['optional' => 'given', 'nullable' => 'given', 'mandatory' => 'given']);

        $object = $dic->load(TestCaseNamedParams::class);
        $this->assertSame('given', $object->mandatory);
        $this->assertSame('given', $object->optional);
        $this->assertSame('given', $object->nullable);
    }

    public function testNamedParametersPartiallyGivenUseDefaultAndNull(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->register(TestCaseNamedParams::class, null, ['mandatory' => 'given']);

        $object = $dic->load(TestCaseNamedParams::class);
        $this->assertSame('given', $object->mandatory);
        $this->assertSame('default', $object->optional);
        $this->assertNull($object->nullable);
    }

    public function testNamedParametersMissingMandatory(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->register(TestCaseNamedParams::class, null, ['optional' => 'given']);

        $this->expectException(\ReflectionException::class);
        $this->expectExceptionMessage('Mandatory parameter mandatory of class ' . TestCaseNamedParams::class . ' was not set!');
        $dic->load(TestCaseNamedParams::class);
    }

    public static function notInstantiableLabelProvider(): array
    {
        return [
            'interface with list parameters' => [TestCaseInterface::class, ['value']],
            'interface with named parameters' => [TestCaseInterface::class, ['value' => 'value']],
            'abstract class with list parameters' => [TestCaseAbstract::class, ['value']],
            'abstract class with named parameters' => [TestCaseAbstract::class, ['value' => 'value']],
        ];
    }

    #[DataProvider('notInstantiableLabelProvider')]
    public function testNotInstantiableLabelWithParametersThrows(string $label, array $parameters): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->register($label, null, $parameters);

        $this->expectException(\ReflectionException::class);
        $this->expectExceptionMessage('Class ' . $label . ' is not instantiable (interface/abstract class?).');
        $dic->load($label);
    }

    public function testClassNameMatchingPhpFunctionIsNotCalled(): void
    {
        // Global class "Max" collides with the PHP function max() for is_callable()
        if (!class_exists('Max', false)) {
            class_alias(TestCaseNoConstructor::class, 'Max');
        }
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->register('Max');

        $this->assertInstanceOf(TestCaseNoConstructor::class, $dic->load('Max'));
    }

    public function testRegisterCallableWithArrayCallable(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->registerCallable(TestCaseNoConstructor::class, [TestCaseStaticFactory::class, 'create']);

        $this->assertInstanceOf(TestCaseNoConstructor::class, $dic->load(TestCaseNoConstructor::class));
    }

    public function testScalarUnionTypeUsesDefault(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->register(TestCaseScalarUnionDefault::class);

        $this->assertSame(5, $dic->load(TestCaseScalarUnionDefault::class)->value);
    }

    public function testClassUnionTypeUsesDefault(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->register(TestCaseClassUnionDefault::class);

        $this->assertInstanceOf(TestCaseNoConstructor::class, $dic->load(TestCaseClassUnionDefault::class)->dependency);
    }

    public function testUnionTypeWithoutDefaultThrows(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->register(TestCaseUnionNoDefault::class);

        $this->expectException(ConstructorParameterTypeNotFoundException::class);
        $this->expectExceptionMessage(
            'Parameter $dependency of class ' . TestCaseUnionNoDefault::class . ' has a union or intersection type without default value.'
        );
        $dic->load(TestCaseUnionNoDefault::class);
    }

    public function testNoConstructor(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->register(TestCaseNoConstructor::class, null, ['value' => 'string']);

        $this->expectException(\ReflectionException::class);
        $this->expectExceptionMessage('Class has no defined constructor but has construction parameters defined!');
        $dic->load(TestCaseNoConstructor::class);
    }

    public function testParametersNotEqual(): void
    {
        $di = new HttpDependencyInjection([], []);
        $dic = new DependencyInjectionContainer($di);
        $dic->register(TestCaseType::class, null, ['value' => 'string', 'test' => 'test']);

        $this->expectException(\ReflectionException::class);
        $this->expectExceptionMessage('Parameters are not equal to the parameters wanted in constructor, maybe naming?');
        $dic->load(TestCaseType::class);
    }
}

class TestCaseNoType {
    public function __construct($value)
    {
    }
}

class TestCaseType {
    public function __construct($value = null)
    {
    }
}

class TestCaseSubClass {
    public function __construct(TestCaseType $type)
    {
    }
}

class TestCaseNoConstructor {

}

class TestCaseNamedParams {
    public function __construct(
        public string $mandatory,
        public string $optional = 'default',
        public ?string $nullable = null
    ) {
    }
}

class TestCaseScalarUnionDefault {
    public function __construct(public int|string $value = 5)
    {
    }
}

class TestCaseClassUnionDefault {
    public function __construct(public TestCaseNoConstructor|TestCaseType $dependency = new TestCaseNoConstructor())
    {
    }
}

class TestCaseUnionNoDefault {
    public function __construct(public TestCaseNoConstructor|TestCaseType $dependency)
    {
    }
}


interface TestCaseInterface {
}

abstract class TestCaseAbstract {
    public function __construct(public string $value)
    {
    }
}


class TestCaseStaticFactory {
    public static function create(): TestCaseNoConstructor
    {
        return new TestCaseNoConstructor();
    }
}
