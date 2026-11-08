<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Persistence;

use App\Domain\Booking\BookingQueryRepository;
use App\Domain\Booking\BookingReadModel;
use App\Domain\Booking\BookingSlot;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Ramsey\Uuid\Uuid;

final readonly class EloquentBookingQueryRepository implements BookingQueryRepository
{
    public function __construct(
        private ConnectionInterface $db,
    ) {}

    /**
     * @return list<BookingReadModel>
     */
    public function getByAuthor(string $authorId, int $limit, int $offset): array
    {
        $records = $this->db->table('bookings')
            ->where('author_id', $authorId)
            ->orderByDesc('starts_at')
            ->limit($limit)
            ->offset($offset)
            ->get();

        $bookings = [];

        foreach ($records as $record) {
            $slot = BookingSlot::fromUtc(
                startUtc: new DateTimeImmutable($record->starts_at, new DateTimeZone('UTC')),
                endUtc: new DateTimeImmutable($record->ends_at, new DateTimeZone('UTC')),
            );

            $bookings[] = new BookingReadModel(
                id: Uuid::fromString($record->id),
                roomId: $record->room_id,
                startsAtUtc: $slot->startUtc(),
                endsAtUtc: $slot->endUtc(),
                durationMinutes: $slot->durationInMinutes(),
            );
        }

        return $bookings;
    }

    public function countByAuthor(string $authorId): int
    {
        return $this->db->table('bookings')
            ->where('author_id', $authorId)
            ->count();
    }
}