<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Adapters;

use App\Domain\Booking\OfficeSchedule;
use DateTimeImmutable;

final readonly class WeekdayOfficeSchedule implements OfficeSchedule
{
    public function isWorkingDay(DateTimeImmutable $localDate): bool
    {
        return (int) $localDate->format('N') < 6;
    }
}
