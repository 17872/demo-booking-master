<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use DateTimeImmutable;

interface BookingQueryRepository
{
    /**
     * @return list<BookingReadModel>
     */
    public function getByAuthor(string $userId, int $limit, int $offset): array;

    public function countByAuthor(string $userId): int;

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
