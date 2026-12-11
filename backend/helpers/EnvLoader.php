<?php

declare(strict_types=1);

namespace EduSmart\helpers;

/**
 * Simple zero-dependency .env loader for PHP Native runtime.
 */
final class EnvLoader
{
    public static function load(string $filePath): void
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return;
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }

            $key = trim(substr($trimmed, 0, $pos));
            $value = trim(substr($trimmed, $pos + 1));

            if ($key === '') {
                continue;
            }

            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            $procVal = getenv($key);
            $effective = ($procVal !== false && $procVal !== '') ? $procVal : $value;

            if (!array_key_exists($key, $_ENV)) {
                $_ENV[$key] = $effective;
            }
            if (!array_key_exists($key, $_SERVER)) {
                $_SERVER[$key] = $effective;
            }
        }
    }
}
