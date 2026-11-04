<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use DateTimeImmutable;
use Ramsey\Uuid\UuidInterface;

final class Booking
{
    public function __construct(
        private UuidInterface $id,
        private string $title,
        private UuidInterface $roomId,
        private UuidInterface $userId,
        private DateTimeImmutable $startsAt,
        private DateTimeImmutable $endsAt,
    ) {
    }

    public function getId(): UuidInterface
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getRoomId(): UuidInterface
    {
        return $this->roomId;
    }

    public function getUserId(): UuidInterface
    {
        return $this->userId;
    }

    public function getStartsAt(): DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function getEndsAt(): DateTimeImmutable
    {
        return $this->endsAt;
    }
}
