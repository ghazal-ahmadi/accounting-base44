<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Raised for any expected HTTP failure (validation, auth, not found, ...).
 *
 * The front controller turns it into the standard JSON envelope for API
 * requests and an HTML error page for page requests.
 */
class HttpException extends RuntimeException
{
    /**
     * @param array<string, string> $errors Field level validation messages.
     */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $errors = []
    ) {
        parent::__construct($message);
    }
}
