<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Booking\Exceptions\NotBookingAuthorException;
use Ramsey\Uuid\UuidInterface;

final class Booking
{
    private function __construct(
        private readonly UuidInterface $id,
        private readonly string $roomId,
        private readonly string $userId,
        private string $title,
        private BookingSlot $slot,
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

    public function getId(): UuidInterface
    {
        return $this->id;
    }

    public function getRoomId(): string
    {
        return $this->roomId;
    }

    public function getUserId(): string
    {
        return $this->userId;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getSlot(): BookingSlot
    {
        return $this->slot;
    }

    public function ensureCanBeCancelledBy(string $userId): void
    {
        if ($this->userId !== $userId) {
            throw new NotBookingAuthorException('Only the author can cancel this booking.');
        }
    }
}
