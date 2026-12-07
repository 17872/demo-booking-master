<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Persistence\Eloquent;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingQueryRepository;
use App\Domain\Booking\BookingReadModel;
use App\Domain\Booking\BookingRepository;
use App\Domain\Booking\BookingSlot;
use App\Domain\Booking\Exceptions\BookingNotFoundException;
use App\Domain\Booking\Exceptions\RoomAlreadyBookedException;
use App\Domain\Booking\Exceptions\RoomNotFoundException;
use App\Domain\Booking\Exceptions\UserNotFoundException;
use App\Domain\Booking\RoomBookingsForTodayReadModel;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

use function sprintf;
use function str_contains;

final readonly class EloquentBookingRepository implements BookingRepository, BookingQueryRepository
{
    public function __construct(
        private ConnectionInterface $db,
    ) {
    }

    public function saveExclusively(Booking $booking): void
    {
        try {
            $this->db->transaction(function () use ($booking): void {
                $this->lockRoom($booking->getRoomId());

                if ($this->hasOverlap($booking->getRoomId(), $booking->getSlot())) {
                    throw new RoomAlreadyBookedException('Room is already booked for this time slot.');
                }

                $now = new DateTimeImmutable();

                $this->db->table('bookings')->insert([
                    'id' => $booking->getId()->toString(),
                    'room_id' => $booking->getRoomId(),
                    'user_id' => $booking->getUserId(),
                    'title' => $booking->getTitle(),
                    'starts_at' => $booking->getSlot()->startUtc(),
                    'ends_at' => $booking->getSlot()->endUtc(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
        } catch (QueryException $exception) {
            if ($this->isExclusionViolation($exception)) {
                throw new RoomAlreadyBookedException(
                    'Room is already booked for this time slot.',
                    previous: $exception,
                );
            }

            if ($this->isForeignKeyViolation($exception)) {
                throw new UserNotFoundException(
                    'Booking author no longer exists.',
                    previous: $exception,
                );
            }

            throw $exception;
        }
    }

    public function getById(UuidInterface $id): Booking
    {
        $record = $this->db->table('bookings')
            ->where('id', $id->toString())
            ->first();

        if ($record === null) {
            throw new BookingNotFoundException(sprintf('Booking %s not found.', $id->toString()));
        }

        return Booking::reconstitute(
            id: Uuid::fromString((string) $record->id),
            roomId: (string) $record->room_id,
            userId: (string) $record->user_id,
            title: (string) $record->title,
            slot: BookingSlot::fromUtc(
                startUtc: new DateTimeImmutable((string) $record->starts_at, new DateTimeZone('UTC')),
                endUtc: new DateTimeImmutable((string) $record->ends_at, new DateTimeZone('UTC')),
            ),
        );
    }

    public function deleteExclusively(Booking $booking): void
    {
        $this->db->transaction(function () use ($booking): void {
            $this->lockRoom($booking->getRoomId());

            $deleted = $this->db->table('bookings')
                ->where('id', $booking->getId()->toString())
                ->delete();

            if ($deleted === 0) {
                throw new BookingNotFoundException(
                    sprintf('Booking %s not found.', $booking->getId()->toString()),
                );
            }
        });
    }

    /**
     * @return list<BookingReadModel>
     */
    public function getByAuthor(string $userId, int $limit, int $offset): array
    {
        $records = $this->db->table('bookings')
            ->where('user_id', $userId)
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

    public function countByAuthor(string $userId): int
    {
        return $this->db->table('bookings')
            ->where('user_id', $userId)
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
        $utcStart = $localDateStart->setTimezone(new DateTimeZone('UTC'));
        $utcEnd = $localDateEnd->setTimezone(new DateTimeZone('UTC'));

        $records = $this->db->table('bookings')
            ->where('room_id', $roomId)
            ->where('starts_at', '<', $utcEnd)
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
                userId: $record->user_id,
                startsAtUtc: $slot->startUtc(),
                endsAtUtc: $slot->endUtc(),
                durationMinutes: $slot->durationInMinutes(),
            );
        }

        return $bookings;
    }

    private function lockRoom(string $roomId): void
    {
        $room = $this->db->table('rooms')
            ->select('id')
            ->where('id', $roomId)
            ->lockForUpdate()
            ->first();

        if ($room === null) {
            throw new RoomNotFoundException(sprintf('Room %s not found.', $roomId));
        }
    }

    private function hasOverlap(string $roomId, BookingSlot $slot): bool
    {
        return $this->db->table('bookings')
            ->where('room_id', $roomId)
            ->where('starts_at', '<', $slot->endUtc())
            ->where('ends_at', '>', $slot->startUtc())
            ->exists();
    }

    private function isExclusionViolation(QueryException $exception): bool
    {
        return $exception->getCode() === '23P01'
            || str_contains($exception->getMessage(), 'bookings_no_overlap');
    }

    private function isForeignKeyViolation(QueryException $exception): bool
    {
        return $exception->getCode() === '23503';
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
