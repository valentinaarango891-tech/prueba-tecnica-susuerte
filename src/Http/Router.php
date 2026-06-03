<?php

declare(strict_types=1);

namespace Susuerte\Http;

use Susuerte\Exceptions\NotFoundException;

/**
 * Router minimalista con soporte para parametros nombrados ({id}).
 *
 * No usamos FastRoute ni equivalentes para mantener la app sin dependencias.
 * Para una API de 2 endpoints, ~50 lineas son mas que suficientes.
 *
 * Las rutas se registran como (metodo, patron, handler). Cuando una ruta
 * coincide, los parametros capturados ({id} → 42) se inyectan en el Request.
 */
final class Router
{
    /** @var list<array{method: string, pattern: string, regex: string, params: list<string>, handler: callable}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler): void
    {
        // Convierte "/api/usuarios/{id}/tiquetes" en un regex con named groups.
        $params = [];
        $regex = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            function (array $m) use (&$params): string {
                $params[] = $m[1];
                // [^/]+ → cualquier cosa salvo /, evita capturar segmentos extra.
                return '([^/]+)';
            },
            $pattern,
        );

        $this->routes[] = [
            'method'  => strtoupper($method),
            'pattern' => $pattern,
            'regex'   => '#^' . $regex . '$#',
            'params'  => $params,
            'handler' => $handler,
        ];
    }

    /**
     * Resuelve y ejecuta la ruta. Lanza NotFoundException si no hay match.
     */
    public function dispatch(Request $request): mixed
    {
        $matchedPathButWrongMethod = false;

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $request->path, $matches)) {
                continue;
            }

            if ($route['method'] !== $request->method) {
                $matchedPathButWrongMethod = true;
                continue;
            }

            // matches[0] es la coincidencia completa; los grupos empiezan en [1].
            array_shift($matches);
            $request->pathParams = array_combine($route['params'], $matches);

            return ($route['handler'])($request);
        }

        if ($matchedPathButWrongMethod) {
            // 405 Method Not Allowed seria mas semantico, pero la prueba no
            // lo solicita; lo manejamos como 404 para mantener el contrato.
            throw new NotFoundException('Ruta no encontrada.');
        }

        throw new NotFoundException('Ruta no encontrada.');
    }
}
