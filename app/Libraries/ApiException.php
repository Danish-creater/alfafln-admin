<?php

namespace App\Libraries;

use RuntimeException;

/** An error the API reports to the client as {"error": {code, message, fields}}. */
class ApiException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 400,
        public readonly array $fields = [],
    ) {
        parent::__construct($message, $status);
    }
}
