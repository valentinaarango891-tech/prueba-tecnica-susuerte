<?php

declare(strict_types=1);

namespace Susuerte\Repositories;

use PDO;

/**
 * Persistencia del store de idempotencia (Parte 6 - Reto de Creatividad).
 */
final class IdempotencyRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * Busca un registro previo por su clave.
     *
     * @return array{tiquete_id:int, response_body:string}|null
     */
    public function find(string $clave): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT tiquete_id, response_body
             FROM idempotency_keys
             WHERE clave = :clave LIMIT 1'
        );
        $stmt->bindValue(':clave', $clave, PDO::PARAM_STR);
        $stmt->execute();

        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    /**
     * Almacena el resultado de la operacion contra una clave.
     *
     * UNIQUE en la columna 'clave' garantiza que dos requests concurrentes
     * con la misma clave no puedan duplicarse — el segundo recibira un
     * PDOException de integridad que el caller debe interpretar.
     */
    public function store(string $clave, int $tiqueteId, array $responseBody): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO idempotency_keys (clave, tiquete_id, response_body)
             VALUES (:clave, :tid, :body)'
        );
        $stmt->bindValue(':clave', $clave, PDO::PARAM_STR);
        $stmt->bindValue(':tid', $tiqueteId, PDO::PARAM_INT);
        $stmt->bindValue(':body', json_encode($responseBody, JSON_THROW_ON_ERROR), PDO::PARAM_STR);
        $stmt->execute();
    }
}
