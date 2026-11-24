<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Adapters;

use App\Domain\Booking\OfficeSchedule;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

final readonly class DatabaseOfficeSchedule implements OfficeSchedule
{
    public function __construct(
        private ConnectionInterface $db,
    ) {
    }

    public function isWorkingDay(string $officeId, DateTimeImmutable $localDate): bool
    {
        $dayOfWeek = (int) $localDate->format('N');

        if ($dayOfWeek >= 6) {
            return false;
        }

        // $isHoliday = $this->db->table('office_holidays')
        //     ->where('office_id', $officeId)
        //     ->where('date', $localDate->format('Y-m-d'))
        //     ->exists();

        return true;
    }
}
