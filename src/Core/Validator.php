<?php

declare(strict_types=1);

namespace App\Core;

final class Validator
{
    private array $errors = [];

    public function required(string $field, mixed $value, string $label): self
    {
        if (trim((string) ($value ?? '')) === '') {
            $this->errors[$field] = "{$label} é obrigatório.";
        }
        return $this;
    }

    public function maxLen(string $field, mixed $value, int $max, string $label): self
    {
        $v = trim((string) ($value ?? ''));
        if ($v !== '' && str_len($v) > $max) {
            $this->errors[$field] = "{$label} deve ter no máximo {$max} caracteres.";
        }
        return $this;
    }

    public function email(string $field, mixed $value, string $label = 'E-mail'): self
    {
        $v = trim((string) ($value ?? ''));
        if ($v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
            $this->errors[$field] = "{$label} inválido.";
        }
        return $this;
    }

    public function date(string $field, mixed $value, string $label = 'Data'): self
    {
        $v = trim((string) ($value ?? ''));
        if ($v === '') {
            return $this;
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $v);
        if (!$dt || $dt->format('Y-m-d') !== $v) {
            $this->errors[$field] = "{$label} inválida (formato esperado AAAA-MM-DD).";
        }
        return $this;
    }

    public function time(string $field, mixed $value, string $label = 'Horário'): self
    {
        $v = trim((string) ($value ?? ''));
        if ($v === '') {
            return $this;
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) {
            $this->errors[$field] = "{$label} inválido (formato HH:MM).";
        }
        return $this;
    }

    public function positiveNumber(string $field, mixed $value, string $label, bool $allowZero = false): self
    {
        if (!is_numeric($value)) {
            $this->errors[$field] = "{$label} deve ser numérico.";
            return $this;
        }
        $num = (float) $value;
        if ($allowZero ? $num < 0 : $num <= 0) {
            $this->errors[$field] = $allowZero
                ? "{$label} não pode ser negativo."
                : "{$label} deve ser maior que zero.";
        }
        return $this;
    }

    public function inArray(string $field, mixed $value, array $allowed, string $label): self
    {
        if (!in_array($value, $allowed, true)) {
            $this->errors[$field] = "{$label} possui valor inválido.";
        }
        return $this;
    }

    public function addError(string $field, string $message): self
    {
        $this->errors[$field] = $message;
        return $this;
    }

    public function fails(): bool
    {
        return !empty($this->errors);
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): string
    {
        return reset($this->errors) ?: 'Dados inválidos.';
    }
}
