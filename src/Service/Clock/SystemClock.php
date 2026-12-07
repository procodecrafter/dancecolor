<?php

declare(strict_types=1);

namespace App\Service\Clock;

use DateTimeImmutable;
use DateTimeZone;

final readonly class SystemClock implements ClockInterface
{
    public function __construct(
        private string $timezone = 'Europe/Moscow',
    ) {
    }

    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone($this->timezone));
    }
}
