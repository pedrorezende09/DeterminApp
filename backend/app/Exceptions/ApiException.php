<?php

namespace App\Exceptions;

use App\Support\ApiErrorCode;
use Exception;

class ApiException extends Exception
{
    public function __construct(
        public readonly ApiErrorCode $errorCode,
        string $message,
        public readonly int $status,
        public readonly ?array $errors = null,
        public readonly array $meta = [],
    ) {
        parent::__construct($message);
    }
}
