<?php

declare(strict_types=1);

namespace Susuerte\Http;

/**
 * Helper para emitir respuestas JSON con el codigo HTTP correcto.
 *
 * Mantener este envio centralizado evita:
 *  - duplicar header('Content-Type: application/json') en cada endpoint,
 *  - olvidar el http_response_code(),
 *  - inconsistencias en el flag JSON_THROW_ON_ERROR.
 */
final class Response
{
    /**
     * Emite una respuesta JSON y termina la ejecucion.
     *
     * @param array<string, mixed>|list<mixed>|null $data
     */
    public static function json(array|null $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');

        if ($data === null) {
            exit;
        }

        echo json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
        exit;
    }

    /**
     * Respuesta de error estandar.
     *
     * Formato {"error": {"code": "STRING_CODE", "message": "..."}} para que
     * el cliente pueda distinguir tipos de error sin parsear el mensaje.
     */
    public static function error(int $status, string $code, string $message, array $extra = []): never
    {
        self::json([
            'error' => array_merge([
                'code'    => $code,
                'message' => $message,
            ], $extra),
        ], $status);
    }
}
