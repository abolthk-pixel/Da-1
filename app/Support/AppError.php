<?php

namespace App\Support;

use RuntimeException;

/**
 * Operational error — its message is safe to show to the client.
 * Mirrors the Node backend's AppError (utils/helpers.js): carries an HTTP
 * status code and, optionally, a structured `errors` list (e.g. validation
 * errors: [{ field, message }]).
 */
class AppError extends RuntimeException
{
    public int $statusCode;

    /** @var array<int, array{field: string, message: string}>|null */
    public ?array $errors;

    public function __construct(string $message, int $statusCode = 400, ?array $errors = null)
    {
        parent::__construct($message);
        $this->statusCode = $statusCode;
        $this->errors = $errors;
    }
}
