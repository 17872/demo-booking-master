<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Booking\Exceptions\OfficeIsClosedException;
use DateTimeZone;

use function sprintf;

final readonly class BookingCreationPolicy
{
    public function __construct(
        private OfficeWorkingHours $workingHours,
        private OfficeSchedule $officeSchedule,
    ) {
    }

    public function ensureCanCreate(
        RoomReadModel $room,
        BookingSlot $slot,
        DateTimeZone $officeTimezone,
    ): void {
        $this->workingHours->ensureSlotFits($slot, $officeTimezone);

        $localDate = $slot->localStart($officeTimezone);

        if (!$this->officeSchedule->isWorkingDay($room->officeId, $localDate)) {
            throw new OfficeIsClosedException(
                sprintf('Office is closed on %s.', $localDate->format('Y-m-d')),
            );
        }
    }
}
