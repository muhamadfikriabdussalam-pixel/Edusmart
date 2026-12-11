<?php

declare(strict_types=1);

namespace EduSmart\middleware;

use EduSmart\helpers\Request;
use EduSmart\helpers\Response;

/**
 * Enforces configured CORS policy strictly without wildcard credentials.
 */
final class CorsMiddleware
{
    /**
     * @param array<int, string> $allowedOrigins
     */
    public function __construct(private readonly array $allowedOrigins)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        $origin = $request->header('origin');
        $isAllowed = $origin !== null && in_array($origin, $this->allowedOrigins, true);

        if ($request->method === 'OPTIONS') {
            $resp = Response::makeSuccess('OK', null, null, 204);
            return $isAllowed ? $this->applyCorsHeaders($resp, $origin) : $resp;
        }

        /** @var Response $response */
        $response = $next($request);
        return $isAllowed ? $this->applyCorsHeaders($response, $origin) : $response;
    }

    private function applyCorsHeaders(Response $response, string $origin): Response
    {
        return $response
            ->withHeader('Access-Control-Allow-Origin', $origin)
            ->withHeader('Vary', 'Origin')
            ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS')
            ->withHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type, Accept')
            ->withHeader('Access-Control-Max-Age', '3600');
    }
}
