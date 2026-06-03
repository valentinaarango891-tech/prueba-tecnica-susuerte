<?php

declare(strict_types=1);

namespace Susuerte\Config;

/**
 * Cargador minimalista de variables de entorno desde .env.
 *
 * Decision: no usamos vlucas/phpdotenv para mantener la app sin dependencias
 * runtime (todo el composer.json runtime esta vacio salvo extensiones nativas).
 * La logica es trivial — KEY=VALUE por linea, comentarios con #.
 */
final class Env
{
    private static bool $loaded = false;

    public static function load(string $path): void
    {
        if (self::$loaded || !is_file($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (!str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value, " \t\n\r\0\x0B\"'");

            // Solo seteamos si no esta ya definido en el entorno real
            // (permite override desde docker, CI, etc.).
            if (getenv($key) === false) {
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
            }
        }

        self::$loaded = true;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $value = getenv($key);
        if ($value === false || $value === '') {
            return $default;
        }
        return $value;
    }

    public static function require(string $key): string
    {
        $value = self::get($key);
        if ($value === null) {
            throw new \RuntimeException("Variable de entorno requerida no definida: {$key}");
        }
        return $value;
    }
}
