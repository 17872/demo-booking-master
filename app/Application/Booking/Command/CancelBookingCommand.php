<?php

declare(strict_types=1);

namespace App\Application\Booking\Command;

final readonly class CancelBookingCommand
{
    public function __construct(
        public string $bookingId,
        public string $userId,
    ) {
    }
}
