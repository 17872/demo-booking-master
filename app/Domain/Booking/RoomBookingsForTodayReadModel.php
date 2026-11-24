<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use DateTimeImmutable;
use Ramsey\Uuid\UuidInterface;

final readonly class RoomBookingsForTodayReadModel
{
    public function __construct(
        public UuidInterface $id,
        public string $roomId,
        public string $authorId,
        public DateTimeImmutable $startsAtUtc,
        public DateTimeImmutable $endsAtUtc,
        public int $durationMinutes,
    ) {
    }
}
