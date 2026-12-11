<?php

declare(strict_types=1);

namespace EduSmart\helpers;

/**
 * Lightweight modular HTTP router with path parameter extraction and per-route middleware.
 */
final class Router
{
    /** @var array<int, array{method: string, pattern: string, regex: string, handler: callable, middleware: array<int, callable>}> */
    private array $routes = [];

    /**
     * @param array<int, callable> $middleware
     */
    public function add(string $method, string $pattern, callable $handler, array $middleware = []): void
    {
        $normalized = rtrim($pattern, '/') ?: '/';
        $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', static function (array $m): string {
            return '(?P<' . $m[1] . '>[^/]+)';
        }, $normalized);

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $normalized,
            'regex' => '#^' . $regex . '$#',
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

            $params = [];
            foreach ($matches as $key => $val) {
                if (is_string($key)) {
                    $params[$key] = $val;
                }
            }
            $req = $request->withRouteParams($params);

            $next = static fn (Request $r): Response => ($route['handler'])($r);
            foreach (array_reverse($route['middleware']) as $mw) {
                $currentNext = $next;
                $next = static fn (Request $r): Response => $mw($r, $currentNext);
            }

            return $next($req);
        }

        throw new HttpException(404, 'Endpoint tidak ditemukan.');
    }
}
