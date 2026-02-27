<?php

namespace Abdasis\Duitku\Exceptions;

use RuntimeException;

class DuitkuApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 0,
        public readonly ?string $responseBody = null,
    ) {
        parent::__construct($message, $statusCode);
    }
}
