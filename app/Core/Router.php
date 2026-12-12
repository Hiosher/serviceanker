<?php
declare(strict_types=1);

namespace App\Core;

use App\Middleware\MiddlewareInterface;
use App\Middleware\RbacMiddleware;

final class Router
{
    /** @var array<int, array{method: string, pattern: string, handler: array|callable, middlewares: array}> */
    private array $routes = [];

    /** @var array<int, class-string<MiddlewareInterface>|MiddlewareInterface> */
    private array $globalMiddlewares = [];

    public function addGlobalMiddleware(string|MiddlewareInterface $middleware): void
    {
        $this->globalMiddlewares[] = $middleware;
    }

    public function get(string $path, array|callable $handler, array $middlewares = []): self
    {
        return $this->addRoute('GET', $path, $handler, $middlewares);
    }

    public function post(string $path, array|callable $handler, array $middlewares = []): self
    {
        return $this->addRoute('POST', $path, $handler, $middlewares);
    }

    public function put(string $path, array|callable $handler, array $middlewares = []): self
    {
        return $this->addRoute('PUT', $path, $handler, $middlewares);
    }

    public function patch(string $path, array|callable $handler, array $middlewares = []): self
    {
        return $this->addRoute('PATCH', $path, $handler, $middlewares);
    }

    public function delete(string $path, array|callable $handler, array $middlewares = []): self
    {
        return $this->addRoute('DELETE', $path, $handler, $middlewares);
    }

    public function addRoute(string $method, string $path, array|callable $handler, array $middlewares = []): self
    {
        // Konvertiert z.B. /tickets/{id} in einen benannten Regex-Ausdruck
        $regex = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $path);
        $pattern = '#^' . $regex . '$#';

        $this->routes[] = [
            'method'      => strtoupper($method),
            'pattern'     => $pattern,
            'handler'     => $handler,
            'middlewares' => $middlewares,
        ];

        return $this;
    }

    public function matches(Request $request): bool
    {
        $method = $request->method();
        if ($method === 'HEAD') {
            $method = 'GET';
        }
        $path = $request->path();

        foreach ($this->routes as $route) {
            if ($route['method'] === $method && preg_match($route['pattern'], $path) === 1) {
                return true;
            }
        }

        return false;
    }

    public function dispatch(Request $request): mixed
    {
        $method = $request->method();
        if ($method === 'HEAD') {
            $method = 'GET';
        }
        $path   = $request->path();

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }

            if (preg_match($route['pattern'], $path, $matches)) {
                $params = array_filter($matches, static fn($key) => !is_int($key), ARRAY_FILTER_USE_KEY);
                $request->setRouteParams($params);

                $pipeline = array_merge($this->globalMiddlewares, $route['middlewares']);
                return $this->runPipeline($request, $pipeline, $route['handler'], $params);
            }
        }

        $notFoundMsg = Translator::trans('errors.http.404_message');
        Response::abort($request, 404, $notFoundMsg === 'errors.http.404_message' ? 'Die angeforderte Ressource wurde nicht gefunden.' : $notFoundMsg);
    }

    private function runPipeline(Request $request, array $middlewares, array|callable $handler, array $params): mixed
    {
        $coreAction = static function (Request $req) use ($handler, $params) {
            if (is_callable($handler)) {
                return $handler($req, ...array_values($params));
            }

            [$controllerClass, $action] = $handler;
            $controller = Container::getInstance()->get($controllerClass);
            return $controller->{$action}($req, ...array_values($params));
        };

        $runner = array_reduce(
            array_reverse($middlewares),
            function (callable $next, string|MiddlewareInterface $middleware): callable {
                return function (Request $req) use ($next, $middleware) {
                    $instance = $this->resolveMiddleware($middleware);
                    return $instance->handle($req, $next);
                };
            },
            $coreAction
        );

        return $runner($request);
    }

    private function resolveMiddleware(string|MiddlewareInterface $middleware): MiddlewareInterface
    {
        if ($middleware instanceof MiddlewareInterface) {
            return $middleware;
        }

        // Kurzschreibweise für Routen erlaubt: 'can:audit.view' -> RbacMiddleware('audit.view')
        if (str_starts_with($middleware, 'can:')) {
            $permission = substr($middleware, 4);
            return new RbacMiddleware($permission);
        }

        // Kurzschreibweise für Modul-Schutz: 'module:ticketing' -> ModuleEnabledMiddleware('ticketing')
        if (str_starts_with($middleware, 'module:')) {
            $moduleKey = substr($middleware, 7);
            return new \App\Middleware\ModuleEnabledMiddleware($moduleKey);
        }

        return new $middleware();
    }
}