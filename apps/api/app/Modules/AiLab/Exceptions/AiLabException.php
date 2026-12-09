<?php

namespace App\Modules\AiLab\Exceptions;

use RuntimeException;
use Throwable;

class AiLabException extends RuntimeException
{
    /** @param array<string, mixed>|null $details */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
        public readonly ?array $details = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
