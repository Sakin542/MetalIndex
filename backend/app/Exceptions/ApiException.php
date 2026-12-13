<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An expected, client-facing error raised by business logic (services).
 *
 * Its message is shown to the API client as-is, so it must never contain
 * internal details. The central renderer turns it into the standard error
 * envelope with the given HTTP status.
 */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, array<int, string>>|null  $errors
     */
    public function __construct(
        string $message,
        private readonly int $status = 400,
        private readonly ?array $errors = null,
    ) {
        parent::__construct($message);
    }

    public static function conflict(string $message): self
    {
        return new self($message, 409);
    }

    public static function unprocessable(string $message, ?array $errors = null): self
    {
        return new self($message, 422, $errors);
    }

    public function status(): int
    {
        return $this->status;
    }

    /**
     * @return array<string, array<int, string>>|null
     */
    public function errors(): ?array
    {
        return $this->errors;
    }
}
