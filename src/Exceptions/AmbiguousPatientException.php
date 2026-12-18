<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * E-mail e/ou telefone apontam para mais de um paciente distinto.
 * Quem chama deve tratar como erro (nunca escolher um cadastro no chute
 * nem criar um terceiro paciente por cima da ambiguidade).
 */
final class AmbiguousPatientException extends RuntimeException
{
}
