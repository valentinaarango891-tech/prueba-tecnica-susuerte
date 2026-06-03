<?php

declare(strict_types=1);

namespace Susuerte\Exceptions;

/**
 * Errores de validacion de payload: JSON invalido, campos faltantes,
 * tipos incorrectos, valores fuera de rango.
 *
 * Mapea a HTTP 400 Bad Request.
 */
final class ValidationException extends DomainException
{
    /** @var list<string> */
    public readonly array $errors;

    /**
     * @param list<string> $errors Lista de mensajes de error legibles.
     */
    public function __construct(array $errors, string $message = 'Payload invalido.')
    {
        parent::__construct($message);
        $this->errors = $errors;
    }

    public function statusCode(): int
    {
        return 400;
    }

    public function errorCode(): string
    {
        return 'VALIDATION_ERROR';
    }
}
