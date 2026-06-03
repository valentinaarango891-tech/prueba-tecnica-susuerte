<?php

declare(strict_types=1);

namespace Susuerte\Services;

use PDO;
use Susuerte\Exceptions\InsufficientBalanceException;
use Susuerte\Exceptions\NotFoundException;
use Susuerte\Repositories\IdempotencyRepository;
use Susuerte\Repositories\TiqueteRepository;
use Susuerte\Repositories\UsuarioRepository;
use Throwable;

/**
 * Logica de negocio para registrar tiquetes.
 *
 * Esta clase es el guardian de la INVARIANTE CRITICA del dominio:
 * "Descontar saldo y crear el tiquete son indivisibles".
 *
 * Patron implementado:
 *
 *   BEGIN TRANSACTION
 *     SELECT saldo FOR UPDATE      -- lock pesimista sobre la fila del usuario
 *     IF saldo < monto → ROLLBACK + InsufficientBalanceException
 *     UPDATE saldo -= monto
 *     INSERT tiquete
 *   COMMIT
 *
 * El FOR UPDATE evita race conditions clasicas: dos peticiones simultaneas
 * para el mismo usuario se serializan (la segunda espera al COMMIT/ROLLBACK
 * de la primera y lee el saldo ya actualizado).
 *
 * Idempotencia (Parte 6): si el cliente envia un header Idempotency-Key, se
 * verifica antes de iniciar la transaccion. Si la clave ya existe, devolvemos
 * el resultado cacheado sin volver a cobrar.
 */
final class TiqueteService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly UsuarioRepository $usuarios,
        private readonly TiqueteRepository $tiquetes,
        private readonly IdempotencyRepository $idempotency,
    ) {}

    /**
     * Crea un tiquete descontando saldo del usuario en una transaccion.
     *
     * @return array{nuevo: bool, tiquete: array<string,mixed>}
     *         nuevo=true si se acaba de crear; nuevo=false si se devolvio
     *         desde el cache de idempotencia.
     *
     * @throws NotFoundException             si el usuario no existe
     * @throws InsufficientBalanceException  si el saldo es menor al monto
     */
    public function crearTiquete(int $usuarioId, float $monto, ?string $idempotencyKey = null): array
    {
        // -------------------------------------------------------------
        // 1) Short-circuit de idempotencia (Parte 6)
        // -------------------------------------------------------------
        // Si el cliente envio la misma clave, devolvemos el resultado
        // anterior tal cual. No reabrimos transaccion, no recobramos.
        if ($idempotencyKey !== null) {
            $existing = $this->idempotency->find($idempotencyKey);
            if ($existing !== null) {
                $cached = json_decode($existing['response_body'], associative: true);
                return ['nuevo' => false, 'tiquete' => $cached];
            }
        }

        // -------------------------------------------------------------
        // 2) Transaccion ACID
        // -------------------------------------------------------------
        $this->pdo->beginTransaction();

        try {
            // 2.1) Bloquea la fila del usuario hasta el COMMIT.
            //      Evita race conditions: dos requests concurrentes
            //      del mismo usuario se serializan aqui.
            $usuario = $this->usuarios->findByIdForUpdate($usuarioId);

            if ($usuario === null) {
                // Rollback aunque no haya escrituras es seguro y libera el lock.
                $this->pdo->rollBack();
                throw new NotFoundException("Usuario {$usuarioId} no existe.");
            }

            // 2.2) Validacion de saldo (regla de negocio).
            $saldoActual = (float) $usuario['saldo'];

            if ($saldoActual < $monto) {
                $this->pdo->rollBack();
                throw new InsufficientBalanceException($saldoActual, $monto);
            }

            // 2.3) Descuento de saldo.
            $descontado = $this->usuarios->descontarSaldo($usuarioId, $monto);
            if (!$descontado) {
                // No deberia ocurrir si findByIdForUpdate lo encontro, pero
                // defendemos el invariante: si UPDATE no afecto filas, abortar.
                $this->pdo->rollBack();
                throw new \RuntimeException('No se pudo descontar el saldo.');
            }

            // 2.4) Insercion del tiquete.
            $tiqueteId = $this->tiquetes->crear($usuarioId, $monto, 'pendiente');

            // 2.5) Construccion del payload de respuesta antes del commit.
            $payload = [
                'id'         => $tiqueteId,
                'usuario_id' => $usuarioId,
                'monto'      => round($monto, 2),
                'estado'     => 'pendiente',
                'saldo_restante' => round($saldoActual - $monto, 2),
            ];

            // 2.6) Si hay idempotency key, guardamos el resultado DENTRO de
            //      la misma transaccion. Asi el INSERT del tiquete y el de
            //      la clave son atomicos: si el segundo falla, ambos rollback.
            if ($idempotencyKey !== null) {
                $this->idempotency->store($idempotencyKey, $tiqueteId, $payload);
            }

            $this->pdo->commit();

            return ['nuevo' => true, 'tiquete' => $payload];

        } catch (Throwable $e) {
            // Garantia: si la transaccion sigue abierta por cualquier motivo,
            // hacer rollback antes de propagar.
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
