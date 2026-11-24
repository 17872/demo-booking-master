<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use DateTimeImmutable;

interface OfficeSchedule
{
    public function isWorkingDay(string $officeId, DateTimeImmutable $localDate): bool;
}
