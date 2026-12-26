<?php

namespace App\Services;

use RuntimeException;

class FormDraftException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        string $message,
    ) {
        parent::__construct($message);
    }
}
