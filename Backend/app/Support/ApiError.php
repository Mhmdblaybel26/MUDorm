<?php

namespace App\Support;

use RuntimeException;

/**
 * A business rule refused the request (room full, deadline passed ...).
 *
 * Rendered as HTTP 422 (or the given status) with a stable `code` the frontend
 * translates, the parameters for that message, and an English `message` for
 * anyone reading the raw API:
 *   { "message": "...", "code": "roomFull", "params": { "room": "A-101" } }
 */
class ApiError extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly array $params = [],
        string $message = '',
        public readonly int $status = 422,
        public readonly ?string $field = null,
    ) {
        parent::__construct($message !== '' ? $message : $errorCode);
    }

    public static function make(string $code, array $params = [], string $message = '', ?string $field = null): self
    {
        return new self($code, $params, $message, 422, $field);
    }

    public function toArray(): array
    {
        return array_filter([
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
            'params' => $this->params ?: null,
            'field' => $this->field,
        ], fn ($v) => $v !== null);
    }
}
