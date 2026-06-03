<?php

declare(strict_types=1);

namespace Susuerte\Controllers;

use Susuerte\Exceptions\NotFoundException;
use Susuerte\Http\Request;
use Susuerte\Http\Response;
use Susuerte\Http\Validator;
use Susuerte\Repositories\TiqueteRepository;
use Susuerte\Repositories\UsuarioRepository;

/**
 * GET /api/usuarios/{id}/tiquetes
 *
 *   200 → lista (puede estar vacia si el usuario existe pero no tiene tiquetes)
 *   400 → id mal formado
 *   404 → usuario no existe
 *   500 → error inesperado
 */
final class UsuarioController
{
    public function __construct(
        private readonly UsuarioRepository $usuarios,
        private readonly TiqueteRepository $tiquetes,
    ) {}

    public function listarTiquetes(Request $request): never
    {
        $id = Validator::validarIdEntero(
            $request->pathParams['id'] ?? '',
            'id',
        );

        // 1) Verificar existencia del usuario. Distinguir "usuario inexistente"
        //    (404) de "usuario sin tiquetes" (200 + lista vacia) es semantica
        //    REST correcta — una API que devuelve [] en ambos casos miente.
        $usuario = $this->usuarios->findById($id);
        if ($usuario === null) {
            throw new NotFoundException("Usuario {$id} no existe.");
        }

        $tiquetes = $this->tiquetes->listByUsuario($id);

        // 2) Normalizar tipos de salida (DECIMAL llega como string desde MySQL).
        $tiquetesNormalizados = array_map(
            static fn (array $t): array => [
                'id'         => (int) $t['id'],
                'usuario_id' => (int) $t['usuario_id'],
                'monto'      => (float) $t['monto'],
                'estado'     => $t['estado'],
                'creado_en'  => $t['creado_en'],
            ],
            $tiquetes,
        );

        Response::json([
            'data' => [
                'usuario' => [
                    'id'     => (int) $usuario['id'],
                    'nombre' => $usuario['nombre'],
                    'saldo'  => (float) $usuario['saldo'],
                ],
                'tiquetes' => $tiquetesNormalizados,
            ],
            'meta' => [
                'total' => count($tiquetesNormalizados),
            ],
        ], 200);
    }
}
