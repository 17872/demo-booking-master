<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Persistence\Eloquent;

use App\Domain\Booking\BookingQueryRepository;
use App\Domain\Booking\BookingReadModel;
use App\Domain\Booking\BookingSlot;
use App\Domain\Booking\RoomBookingsForTodayReadModel;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Ramsey\Uuid\Uuid;

final readonly class EloquentBookingQueryRepository implements BookingQueryRepository
{
    public function __construct(
        private ConnectionInterface $db,
    ) {
    }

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
            $bookings[] = $this->toBookingReadModel($record);
        }

        return $bookings;
    }

    public function countByAuthor(string $authorId): int
    {
        return $this->db->table('bookings')
            ->where('author_id', $authorId)
            ->count();
    }

    /**
     * @return list<RoomBookingsForTodayReadModel>
     */
    public function getByRoomAndLocalDate(
        string $roomId,
        DateTimeImmutable $localDateStart,
        DateTimeImmutable $localDateEnd,
    ): array {
        // Конвертируем локальные границы дня в UTC для SQL-запроса
        $utcStart = $localDateStart->setTimezone(new DateTimeZone('UTC'));
        $utcEnd = $localDateEnd->setTimezone(new DateTimeZone('UTC'));

        $records = $this->db->table('bookings')
            ->where('room_id', $roomId)
            // Пересечение: бронь начинается до конца дня И заканчивается после начала дня
            ->where('starts_at', '<=', $utcEnd)
            ->where('ends_at', '>', $utcStart)
            ->orderBy('starts_at', 'asc')
            ->get();

        $bookings = [];

        foreach ($records as $record) {
            $slot = BookingSlot::fromUtc(
                startUtc: new DateTimeImmutable($record->starts_at, new DateTimeZone('UTC')),
                endUtc: new DateTimeImmutable($record->ends_at, new DateTimeZone('UTC')),
            );

            $bookings[] = new RoomBookingsForTodayReadModel(
                id: Uuid::fromString($record->id),
                roomId: $record->room_id,
                authorId: $record->author_id,
                startsAtUtc: $slot->startUtc(),
                endsAtUtc: $slot->endUtc(),
                durationMinutes: $slot->durationInMinutes(),
            );
        }

        return $bookings;
    }

    private function toBookingReadModel(object $record): BookingReadModel
    {
        $slot = BookingSlot::fromUtc(
            startUtc: new DateTimeImmutable($record->starts_at, new DateTimeZone('UTC')),
            endUtc: new DateTimeImmutable($record->ends_at, new DateTimeZone('UTC')),
        );

        return new BookingReadModel(
            id: Uuid::fromString($record->id),
            roomId: $record->room_id,
            startsAtUtc: $slot->startUtc(),
            endsAtUtc: $slot->endUtc(),
            durationMinutes: $slot->durationInMinutes(),
        );
    }
}
