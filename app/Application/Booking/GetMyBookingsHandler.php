<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Domain\Booking\BookingQueryRepository;
use App\Domain\Booking\BookingReadModel;

final readonly class GetMyBookingsHandler
{
    private const int DEFAULT_LIMIT = 20;
    private const int MAX_LIMIT = 100;

    public function __construct(
        private BookingQueryRepository $queryRepository,
    ) {
    }

    /**
     * @return array{data: list<BookingReadModel>, total: int, page: int, per_page: int}
     */
    public function handle(string $userId, int $page = 1, int $perPage = self::DEFAULT_LIMIT): array
    {
        $perPage = min($perPage, self::MAX_LIMIT);
        $offset = ($page - 1) * $perPage;

        $bookings = $this->queryRepository->getByAuthor($userId, $perPage, $offset);
        $total = $this->queryRepository->countByAuthor($userId);

        return [
            'data' => $bookings,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }
}
