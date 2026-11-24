<?php

declare(strict_types=1);

namespace App\Application\Booking\Command;

final readonly class CreateBookingCommand
{
    public function __construct(
        public string $roomId,
        public string $userId,
        public string $title,
        public string $startsAtIso,
        public string $endsAtIso,
    ) {
    }
}
