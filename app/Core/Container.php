<?php
declare(strict_types=1);

namespace App\Core;

use Closure;
use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;

/**
 * Leichtgewichtiger Dependency-Injection-Container mit Auto-Wiring.
 */
final class Container
{
    private static ?self $instance = null;

    /** @var array<string, Closure(self): object> */
    private array $bindings = [];

    /** @var array<string, object> */
    private array $singletons = [];

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * @param class-string $abstract
     * @param Closure(self): object $factory
     */
    public function bind(string $abstract, Closure $factory, bool $singleton = false): void
    {
        $this->bindings[$abstract] = function (self $container) use ($abstract, $factory, $singleton): object {
            if ($singleton && isset($this->singletons[$abstract])) {
                return $this->singletons[$abstract];
            }

            $object = $factory($container);
            if ($singleton) {
                $this->singletons[$abstract] = $object;
            }

            return $object;
        };
    }

    /**
     * @param class-string $abstract
     * @param Closure(self): object $factory
     */
    public function singleton(string $abstract, Closure $factory): void
    {
        $this->bind($abstract, $factory, true);
    }

    public function instance(string $abstract, object $instance): void
    {
        $this->singletons[$abstract] = $instance;
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    public function get(string $id): object
    {
        if (isset($this->singletons[$id])) {
            /** @var T */
            return $this->singletons[$id];
        }

        if (isset($this->bindings[$id])) {
            /** @var T */
            return ($this->bindings[$id])($this);
        }

        return $this->autowire($id);
    }

    /**
     * @template T of object
     * @param class-string<T> $className
     * @return T
     */
    private function autowire(string $className): object
    {
        if (!class_exists($className)) {
            throw new RuntimeException("Klasse oder Interface konnte nicht aufgelöst werden: {$className}");
        }

        $reflection = new ReflectionClass($className);
        if (!$reflection->isInstantiable()) {
            throw new RuntimeException("Klasse ist nicht instanziierbar: {$className}");
        }

        $constructor = $reflection->getConstructor();
        if ($constructor === null) {
            return new $className();
        }

        $dependencies = [];
        foreach ($constructor->getParameters() as $param) {
            $type = $param->getType();
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                /** @var class-string $typeName */
                $typeName = $type->getName();
                $dependencies[] = $this->get($typeName);
                continue;
            }

            if ($param->isDefaultValueAvailable()) {
                $dependencies[] = $param->getDefaultValue();
                continue;
            }

            throw new RuntimeException(
                "Abhängigkeit \${$param->getName()} in {$className} kann nicht automatisch aufgelöst werden."
            );
        }

        /** @var T */
        return $reflection->newInstanceArgs($dependencies);
    }
}
