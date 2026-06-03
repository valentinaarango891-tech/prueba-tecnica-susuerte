<?php

declare(strict_types=1);

namespace Susuerte\Controllers;

use Susuerte\Http\Request;
use Susuerte\Http\Response;
use Susuerte\Http\Validator;
use Susuerte\Services\TiqueteService;

/**
 * POST /api/tiquetes
 *
 * Recibe { "usuario_id": int, "monto": float } y devuelve:
 *   201 → tiquete creado
 *   400 → JSON o campos invalidos (lanzado por Validator)
 *   404 → usuario no existe (lanzado por TiqueteService)
 *   422 → saldo insuficiente (lanzado por TiqueteService)
 *   500 → cualquier error inesperado (capturado por bootstrap)
 *
 * Header opcional: Idempotency-Key (Parte 6).
 */
final class TiqueteController
{
    public function __construct(private readonly TiqueteService $service) {}

    public function crear(Request $request): never
    {
        // 1) Validacion del payload — puede lanzar ValidationException (400).
        $data = Validator::validarCrearTiquete($request);

        // 2) Idempotency key opcional, debe parecerse a un UUID/hash.
        //    No imponemos formato estricto, solo limitamos longitud.
        $idempotencyKey = $request->header('Idempotency-Key');
        if ($idempotencyKey !== null) {
            $idempotencyKey = trim($idempotencyKey);
            if ($idempotencyKey === '' || strlen($idempotencyKey) > 80) {
                $idempotencyKey = null;
            }
        }

        // 3) Delegacion al service. Puede lanzar NotFoundException (404) o
        //    InsufficientBalanceException (422), capturadas por el bootstrap.
        $resultado = $this->service->crearTiquete(
            usuarioId:      $data['usuario_id'],
            monto:          $data['monto'],
            idempotencyKey: $idempotencyKey,
        );

        // 4) Si la respuesta vino del cache de idempotencia, indicamos 200
        //    en lugar de 201 (el recurso ya existia, no se creo nada nuevo).
        $statusCode = $resultado['nuevo'] ? 201 : 200;

        Response::json([
            'data' => $resultado['tiquete'],
            'meta' => [
                'idempotent_replay' => !$resultado['nuevo'],
            ],
        ], $statusCode);
    }
}
