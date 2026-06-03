<?php

declare(strict_types=1);

namespace Susuerte\Repositories;

use PDO;

/**
 * Acceso a datos de la tabla 'tiquetes'.
 */
final class TiqueteRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * Inserta un tiquete y retorna el ID generado.
     * El estado por defecto del schema es 'pendiente'.
     */
    public function crear(int $usuarioId, float $monto, string $estado = 'pendiente'): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tiquetes (usuario_id, monto, estado)
             VALUES (:usuario_id, :monto, :estado)'
        );
        $stmt->bindValue(':usuario_id', $usuarioId, PDO::PARAM_INT);
        $stmt->bindValue(':monto', number_format($monto, 2, '.', ''), PDO::PARAM_STR);
        $stmt->bindValue(':estado', $estado, PDO::PARAM_STR);
        $stmt->execute();

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array{id:int,usuario_id:int,monto:string,estado:string,creado_en:string}|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, usuario_id, monto, estado, creado_en
             FROM tiquetes
             WHERE id = :id LIMIT 1'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    /**
     * Lista los tiquetes de un usuario, mas recientes primero.
     *
     * @return list<array{id:int,usuario_id:int,monto:string,estado:string,creado_en:string}>
     */
    public function listByUsuario(int $usuarioId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, usuario_id, monto, estado, creado_en
             FROM tiquetes
             WHERE usuario_id = :uid
             ORDER BY creado_en DESC, id DESC'
        );
        $stmt->bindValue(':uid', $usuarioId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
