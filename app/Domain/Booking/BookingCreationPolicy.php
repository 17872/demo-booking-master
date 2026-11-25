<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use DateTimeZone;

final readonly class BookingCreationPolicy
{
    public function __construct(
        private OfficeWorkingHours $workingHours,
    ) {
    }

    public function ensureCanCreate(
        RoomReadModel $room,
        BookingSlot $slot,
        DateTimeZone $officeTimezone,
    ): void {
        $this->workingHours->ensureSlotFits($slot, $officeTimezone);
    }
}
