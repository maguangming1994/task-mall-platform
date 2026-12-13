<?php

namespace App\Modules\ShortDrama\Exceptions;

use RuntimeException;
use Throwable;

class ShortDramaException extends RuntimeException
{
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
