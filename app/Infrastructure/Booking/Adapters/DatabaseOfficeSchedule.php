<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Adapters;

use App\Domain\Booking\OfficeSchedule;
use DateTimeImmutable;

final readonly class DatabaseOfficeSchedule implements OfficeSchedule
{
    public function isWorkingDay(DateTimeImmutable $localDate): bool
    {
        $dayOfWeek = (int) $localDate->format('N');

        if ($dayOfWeek >= 6) {
            return false;
        }

        return true;
    }
}
