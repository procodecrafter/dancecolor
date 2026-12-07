<?php

declare(strict_types=1);

namespace App\Exception;

final class NotFoundException extends DomainException
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(string $message, array $details = [], string $errorCode = 'NOT_FOUND')
    {
        parent::__construct($message, $errorCode, 404, $details);
    }
}
