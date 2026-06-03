<?php

declare(strict_types=1);

namespace Susuerte\Exceptions;

/**
 * Recurso no encontrado: usuario inexistente, ruta no registrada, etc.
 * Mapea a HTTP 404.
 */
final class NotFoundException extends DomainException
{
    public function statusCode(): int
    {
        return 404;
    }

    public function errorCode(): string
    {
        return 'NOT_FOUND';
    }
}
