<?php

declare(strict_types=1);

namespace App\Exception;

final class ValidationException extends DomainException
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(string $message, array $details = [], string $errorCode = 'VALIDATION_ERROR')
    {
        parent::__construct($message, $errorCode, 400, $details);
    }
}
