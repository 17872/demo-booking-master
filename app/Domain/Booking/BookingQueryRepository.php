<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use DateTimeImmutable;

interface BookingQueryRepository
{
    /**
     * @return list<BookingReadModel>
     */
    public function getByAuthor(string $authorId, int $limit, int $offset): array;

    public function countByAuthor(string $authorId): int;

    /**
     * Возвращает брони комнаты, пересекающиеся с указанным локальным днём.
     * Отсортированы по starts_at ASC (от ранних к поздним).
     *
     * @return list<RoomBookingsForTodayReadModel>
     */
    public function getByRoomAndLocalDate(
        string $roomId,
        DateTimeImmutable $localDateStart,
        DateTimeImmutable $localDateEnd,
    ): array;
}
