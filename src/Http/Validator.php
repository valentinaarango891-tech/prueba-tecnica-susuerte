<?php

declare(strict_types=1);

namespace Susuerte\Http;

use Susuerte\Exceptions\ValidationException;

/**
 * Validador del payload del endpoint POST /api/tiquetes.
 *
 * Reglas:
 *  - usuario_id: entero positivo (>= 1)
 *  - monto: numerico positivo (> 0)
 *
 * Filosofia: acumular TODOS los errores antes de lanzar, no fail-fast.
 * El cliente recibe la lista completa de problemas en un solo round-trip.
 */
final class Validator
{
    /**
     * @return array{usuario_id:int, monto:float}
     * @throws ValidationException
     */
    public static function validarCrearTiquete(Request $request): array
    {
        // 1) JSON parsing fallo en el Request — error de formato.
        if ($request->jsonIsInvalid()) {
            throw new ValidationException(
                ['El cuerpo de la peticion no es un JSON valido.'],
                'JSON invalido.',
            );
        }

        $body = $request->body;
        $errors = [];

        // 2) Campos requeridos presentes.
        if (!array_key_exists('usuario_id', $body)) {
            $errors[] = "El campo 'usuario_id' es requerido.";
        }
        if (!array_key_exists('monto', $body)) {
            $errors[] = "El campo 'monto' es requerido.";
        }

        // 3) Tipos y rangos (solo si el campo esta presente).
        $usuarioId = null;
        if (array_key_exists('usuario_id', $body)) {
            // is_int evita "42" string; pero JSON solo distingue int de string.
            if (!is_int($body['usuario_id']) || $body['usuario_id'] < 1) {
                $errors[] = "El campo 'usuario_id' debe ser un entero positivo.";
            } else {
                $usuarioId = $body['usuario_id'];
            }
        }

        $monto = null;
        if (array_key_exists('monto', $body)) {
            // Aceptamos int y float, pero no string ni booleano.
            if ((!is_int($body['monto']) && !is_float($body['monto'])) || $body['monto'] <= 0) {
                $errors[] = "El campo 'monto' debe ser un numero positivo mayor que 0.";
            } else {
                $monto = (float) $body['monto'];
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        /** @var int $usuarioId */
        /** @var float $monto */
        return ['usuario_id' => $usuarioId, 'monto' => $monto];
    }

    /**
     * Valida que un parametro de ruta sea un entero positivo.
     */
    public static function validarIdEntero(string $valor, string $nombre = 'id'): int
    {
        if (!preg_match('/^\d+$/', $valor)) {
            throw new ValidationException(
                ["El parametro '{$nombre}' debe ser un entero positivo."],
            );
        }
        $int = (int) $valor;
        if ($int < 1) {
            throw new ValidationException(
                ["El parametro '{$nombre}' debe ser un entero positivo."],
            );
        }
        return $int;
    }
}
