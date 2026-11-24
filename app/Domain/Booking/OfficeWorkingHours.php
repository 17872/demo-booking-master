<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Booking\Exceptions\OutsideWorkingHoursException;
use DateTimeZone;

final readonly class OfficeWorkingHours
{
    private const int WORK_START_MINUTES = 9 * 60;
    private const int WORK_END_MINUTES = 20 * 60;

    public function ensureSlotFits(BookingSlot $slot, DateTimeZone $officeTimezone): void
    {
        $start = $slot->localStart($officeTimezone);
        $end = $slot->localEnd($officeTimezone);

        if ($start->format('Y-m-d') !== $end->format('Y-m-d')) {
            throw new OutsideWorkingHoursException('Booking must not cross local office date.');
        }

        $startMinutes = (int) $start->format('G') * 60 + (int) $start->format('i');
        $endMinutes = (int) $end->format('G') * 60 + (int) $end->format('i');

        if ($startMinutes < self::WORK_START_MINUTES || $endMinutes > self::WORK_END_MINUTES) {
            throw new OutsideWorkingHoursException('Booking must fit within 09:00–20:00 office working hours.');
        }
    }
}
