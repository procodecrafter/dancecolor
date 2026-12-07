<?php

declare(strict_types=1);

namespace App\Service\Clock;

use DateTimeImmutable;

interface ClockInterface
{
    public function now(): DateTimeImmutable;
}
