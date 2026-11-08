<?php

declare(strict_types=1);

namespace App\Domain\Booking;

interface BookingQueryRepository
{
    /**
     * Возвращает список броней пользователя, отсортированный по starts_at DESC.
     *
     * @return list<BookingReadModel>
     */
    public function getByAuthor(string $authorId, int $limit, int $offset): array;

    /**
     * Возвращает общее количество броней пользователя.
     */
    public function countByAuthor(string $authorId): int;
}