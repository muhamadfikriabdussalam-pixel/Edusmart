<?php

declare(strict_types=1);

namespace EduSmart\middleware;

use EduSmart\helpers\HttpException;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;

/**
 * File-backed fixed-window rate limiter for sensitive authentication endpoints.
 */
final class RateLimitMiddleware
{
    public function __construct(
        private readonly bool $enabled,
        private readonly int $maxAttempts,
        private readonly int $windowSeconds,
        private readonly string $storageDir
    ) {
    }

    public function __invoke(Request $request, callable $next): Response
    {
        if (!$this->enabled) {
            return $next($request);
        }

        $bucketKey = sha1($request->ipAddress . '|' . $request->method . '|' . $request->path);
        $dir = rtrim($this->storageDir, '/\\');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $file = $dir . DIRECTORY_SEPARATOR . $bucketKey . '.json';
        $now = time();
        $timestamps = [];

        if (is_file($file)) {
            $raw = @file_get_contents($file);
            if ($raw !== false) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $ts) {
                        if (is_int($ts) && ($now - $ts) < $this->windowSeconds) {
                            $timestamps[] = $ts;
                        }
                    }
                }
            }
        }

        if (count($timestamps) >= $this->maxAttempts) {
            throw new HttpException(429, 'Terlalu banyak permintaan. Silakan coba lagi beberapa saat lagi.');
        }

        $timestamps[] = $now;
        @file_put_contents($file, json_encode($timestamps), LOCK_EX);

        return $next($request);
    }
}
