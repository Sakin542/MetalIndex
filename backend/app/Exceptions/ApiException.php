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
     * @param  array<string, string|int>  $headers  Extra response headers, e.g. Retry-After.
     * @param  string|null  $errorCode  For errors the frontend reacts to; it must not depend on the message.
     */
    public function __construct(
        string $message,
        private readonly int $status = 400,
        private readonly ?array $errors = null,
        private readonly array $headers = [],
        private readonly ?string $errorCode = null,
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

    public static function forbidden(string $message): self
    {
        return new self($message, 403);
    }

    public static function tooManyRequests(string $message, int $retryAfterSeconds): self
    {
        return new self($message, 429, null, ['Retry-After' => $retryAfterSeconds]);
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

    /**
     * @return array<string, string|int>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function errorCode(): ?string
    {
        return $this->errorCode;
    }
}
