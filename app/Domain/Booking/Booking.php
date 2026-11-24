<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Booking\Exceptions\NotBookingAuthorException;
use Ramsey\Uuid\UuidInterface;

final class Booking
{
    private function __construct(
        public readonly UuidInterface $id,
        public readonly string $roomId,
        public readonly string $userId,
        public readonly string $title,
        public readonly BookingSlot $slot,
    ) {
    }

    public static function create(
        UuidInterface $id,
        string $roomId,
        string $userId,
        string $title,
        BookingSlot $slot,
    ): self {
        return new self(
            id: $id,
            roomId: $roomId,
            userId: $userId,
            title: $title,
            slot: $slot,
        );
    }

    public static function restore(
        UuidInterface $id,
        string $roomId,
        string $userId,
        string $title,
        BookingSlot $slot,
    ): self {
        return new self(
            id: $id,
            roomId: $roomId,
            userId: $userId,
            title: $title,
            slot: $slot,
        );
    }

    public function ensureCanBeCancelledBy(string $userId): void
    {
        if ($this->userId !== $userId) {
            throw new NotBookingAuthorException('Only the author can cancel this booking.');
        }
    }
}
