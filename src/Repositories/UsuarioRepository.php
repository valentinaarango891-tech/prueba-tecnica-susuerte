<?php

declare(strict_types=1);

namespace Susuerte\Repositories;

use PDO;

/**
 * Acceso a datos de la tabla 'usuarios'.
 *
 * Todas las consultas usan PREPARED STATEMENTS via PDO con bindValue tipado.
 * Esto cierra completamente la superficie de SQL injection.
 */
final class UsuarioRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @return array{id: int, nombre: string, saldo: string, creado_en: string}|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, nombre, saldo, creado_en FROM usuarios WHERE id = :id LIMIT 1'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    /**
     * Lee el usuario y bloquea su fila hasta el COMMIT.
     *
     * IMPORTANTE: debe llamarse SIEMPRE dentro de una transaccion activa,
     * de lo contrario el FOR UPDATE no tiene efecto (se libera inmediato).
     *
     * @return array{id: int, nombre: string, saldo: string}|null
     */
    public function findByIdForUpdate(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, nombre, saldo FROM usuarios WHERE id = :id FOR UPDATE'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    /**
     * Resta el monto del saldo. Devuelve true si afecto una fila.
     */
    public function descontarSaldo(int $usuarioId, float $monto): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE usuarios SET saldo = saldo - :monto WHERE id = :id'
        );
        // bindValue con STR para DECIMAL preserva precision (no convierte a float).
        $stmt->bindValue(':monto', number_format($monto, 2, '.', ''), PDO::PARAM_STR);
        $stmt->bindValue(':id', $usuarioId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() === 1;
    }
}
