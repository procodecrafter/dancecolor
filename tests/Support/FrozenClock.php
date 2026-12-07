<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Service\Clock\ClockInterface;
use DateTimeImmutable;

final readonly class FrozenClock implements ClockInterface
{
    public function __construct(
        private DateTimeImmutable $now,
    ) {
    }

    public static function at(string $datetime, string $timezone = 'Europe/Moscow'): self
    {
        return new self(new DateTimeImmutable($datetime, new \DateTimeZone($timezone)));
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }
}
