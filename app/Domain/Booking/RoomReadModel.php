<?php

declare(strict_types=1);

namespace App\Domain\Booking;

final readonly class RoomReadModel
{
    public function __construct(
        public string $id,
        public string $officeId,
        public string $timezone,
    ) {
    }
}
