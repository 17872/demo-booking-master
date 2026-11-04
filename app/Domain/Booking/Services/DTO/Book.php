<?php

declare(strict_types=1);

namespace App\Domain\Booking\Services\DTO;

use DateTimeImmutable;
use Ramsey\Uuid\UuidInterface;

final readonly class Book
{
    public function __construct(
        private string $title,
        private UuidInterface $roomId,
        private UuidInterface $userId,
        private DateTimeImmutable $startsAt,
        private DateTimeImmutable $endsAt,
    ) {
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
