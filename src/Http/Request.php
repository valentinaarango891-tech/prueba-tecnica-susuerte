<?php

declare(strict_types=1);

namespace Susuerte\Http;

/**
 * Abstraccion del request HTTP entrante.
 *
 * Centraliza el acceso a metodo, ruta, headers y body JSON. Asi los
 * controllers no tocan superglobales directamente y son trivialmente testeables.
 */
final class Request
{
    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $body
     * @param array<string, string> $pathParams
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $headers,
        public readonly array $body,
        public array $pathParams = [],
    ) {}

    public static function fromGlobals(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        // Ruta sin querystring.
        $uri  = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';

        return new self(
            method:  $method,
            path:    $path,
            headers: self::readHeaders(),
            body:    self::readJsonBody(),
        );
    }

    /**
     * @return array<string, string>
     */
    private static function readHeaders(): array
    {
        $headers = [];

        // function_exists para entornos donde getallheaders() no exista (cli, etc.)
        if (function_exists('getallheaders')) {
            $raw = getallheaders();
            if ($raw !== false) {
                foreach ($raw as $name => $value) {
                    $headers[strtolower((string) $name)] = (string) $value;
                }
            }
        }

        // Fallback: reconstruir desde $_SERVER (HTTP_* keys).
        if ($headers === []) {
            foreach ($_SERVER as $key => $value) {
                if (str_starts_with((string) $key, 'HTTP_')) {
                    $name = strtolower(str_replace('_', '-', substr((string) $key, 5)));
                    $headers[$name] = (string) $value;
                }
            }
        }

        return $headers;
    }

    /**
     * Parsea el body JSON.
     *
     * - Body vacio → array vacio (request sin payload, ej. GET).
     * - JSON invalido → array vacio (el controller decide si eso es un 400).
     *
     * @return array<string, mixed>
     */
    private static function readJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || $raw === '') {
            return [];
        }

        try {
            $decoded = json_decode($raw, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            // Marcamos el body como invalido con una clave centinela; los
            // controllers la inspeccionan via header() para emitir 400.
            return ['__invalid_json__' => true];
        }

        return is_array($decoded) ? $decoded : [];
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function jsonIsInvalid(): bool
    {
        return ($this->body['__invalid_json__'] ?? false) === true;
    }
}
