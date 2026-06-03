<?php

declare(strict_types=1);

namespace Susuerte\Exceptions;

use RuntimeException;

/**
 * Excepcion base del dominio. Define el contrato que el handler central
 * usa para mapear a codigo HTTP y codigo de error textual.
 *
 * Sub-clases implementan statusCode() y errorCode().
 */
abstract class DomainException extends RuntimeException
{
    abstract public function statusCode(): int;

    abstract public function errorCode(): string;
}
