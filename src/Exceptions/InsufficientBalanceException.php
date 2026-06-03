<?php

declare(strict_types=1);

namespace Susuerte\Exceptions;

/**
 * Saldo insuficiente para registrar el tiquete.
 *
 * Mapea a HTTP 422 Unprocessable Entity: la peticion esta bien formada
 * sintacticamente, pero viola una regla de negocio.
 *
 * Esta distincion es importante: 400 = "tu request esta mal", 422 = "tu
 * request esta bien pero no puedo procesarlo por una regla del dominio".
 */
final class InsufficientBalanceException extends DomainException
{
    public function __construct(
        public readonly float $saldoActual,
        public readonly float $montoSolicitado,
    ) {
        parent::__construct(sprintf(
            'Saldo insuficiente: saldo actual %.2f, monto solicitado %.2f.',
            $saldoActual,
            $montoSolicitado,
        ));
    }

    public function statusCode(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'INSUFFICIENT_BALANCE';
    }
}
