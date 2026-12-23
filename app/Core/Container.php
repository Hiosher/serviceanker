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

    /** @var array<string, bool> Aktiver Auto-Wiring-Stack zur Erkennung zirkulärer Abhängigkeiten */
    private array $resolving = [];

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

    public function has(string $id): bool
    {
        return isset($this->singletons[$id]) || isset($this->bindings[$id]);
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

        if (isset($this->resolving[$className])) {
            throw new RuntimeException("Zirkuläre Abhängigkeit im DI-Container erkannt: {$className}");
        }

        $reflection = new ReflectionClass($className);
        if (!$reflection->isInstantiable()) {
            throw new RuntimeException("Klasse ist nicht instanziierbar: {$className}");
        }

        $constructor = $reflection->getConstructor();
        if ($constructor === null) {
            return new $className();
        }

        $this->resolving[$className] = true;
        try {
            $dependencies = [];
            foreach ($constructor->getParameters() as $param) {
                $type = $param->getType();
                if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                    /** @var class-string $typeName */
                    $typeName = $type->getName();

                    // 1. Explizit im Container registriert?
                    if ($this->has($typeName)) {
                        $dependencies[] = $this->get($typeName);
                        continue;
                    }

                    // 2. Instanziierbare konkrete Klasse? (Keine DTOs oder Models automatisch instanziieren)
                    if (
                        class_exists($typeName)
                        && !str_starts_with($typeName, 'App\\DTOs\\')
                        && !str_starts_with($typeName, 'App\\Models\\')
                    ) {
                        $paramReflection = new ReflectionClass($typeName);
                        if ($paramReflection->isInstantiable()) {
                            if ($param->isDefaultValueAvailable()) {
                                try {
                                    $dependencies[] = $this->get($typeName);
                                } catch (RuntimeException) {
                                    $dependencies[] = $param->getDefaultValue();
                                }
                                continue;
                            }
                            $dependencies[] = $this->get($typeName);
                            continue;
                        }
                    }

                    // 3. Fallback auf Default-Wert (z. B. ?Closure $handler = null oder ?Interface $service = null)
                    if ($param->isDefaultValueAvailable()) {
                        $dependencies[] = $param->getDefaultValue();
                        continue;
                    }

                    if ($param->allowsNull()) {
                        $dependencies[] = null;
                        continue;
                    }

                    // 4. Nicht auflösbare Pflichtabhängigkeit -> aussagekräftige Exception über get()
                    $dependencies[] = $this->get($typeName);
                    continue;
                }

                if ($param->isDefaultValueAvailable()) {
                    $dependencies[] = $param->getDefaultValue();
                    continue;
                }

                if ($param->allowsNull()) {
                    $dependencies[] = null;
                    continue;
                }

                throw new RuntimeException(
                    "Abhängigkeit \${$param->getName()} in {$className} kann nicht automatisch aufgelöst werden."
                );
            }

            /** @var T */
            return $reflection->newInstanceArgs($dependencies);
        } finally {
            unset($this->resolving[$className]);
        }
    }
}
