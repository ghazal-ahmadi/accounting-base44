<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Minimal regex router with per-route middleware.
 *
 * Paths may contain `{name}` placeholders, which are passed to the handler
 * as an associative array.
 */
final class Router
{
    /**
     * @var list<array{method: string, regex: string, handler: callable, middleware: list<object>}>
     */
    private array $routes = [];

    /**
     * @param list<object> $middleware
     */
    public function get(string $path, callable $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    /**
     * @param list<object> $middleware
     */
    public function post(string $path, callable $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    /**
     * @param list<object> $middleware
     */
    public function put(string $path, callable $handler, array $middleware = []): void
    {
        $this->add('PUT', $path, $handler, $middleware);
    }

    /**
     * @param list<object> $middleware
     */
    public function delete(string $path, callable $handler, array $middleware = []): void
    {
        $this->add('DELETE', $path, $handler, $middleware);
    }

    /**
     * @param list<object> $middleware
     */
    private function add(string $method, string $path, callable $handler, array $middleware): void
    {
        $normalized = $path === '/' ? '/' : rtrim($path, '/');
        $regex = '#^' . preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $normalized) . '$#';

        $this->routes[] = [
            'method' => $method,
            'regex' => $regex,
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(Request $request): Response
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $request->method) {
                continue;
            }

            if (!preg_match($route['regex'], $request->path, $matches)) {
                continue;
            }

            /** @var array<string, string> $params */
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

            return $this->run($route['handler'], $route['middleware'], $request, $params);
        }

        throw new HttpException(404, 'مسیر درخواستی یافت نشد.');
    }

    /**
     * @param list<object> $middleware
     * @param array<string, string> $params
     */
    private function run(callable $handler, array $middleware, Request $request, array $params): Response
    {
        $pipeline = static fn (Request $current): Response => $handler($current, $params);

        foreach (array_reverse($middleware) as $layer) {
            $next = $pipeline;
            $pipeline = static fn (Request $current): Response => $layer->handle($current, $next);
        }

        $result = $pipeline($request);

        if (!$result instanceof Response) {
            throw new RuntimeException('Route handler must return a Response instance.');
        }

        return $result;
    }
}
