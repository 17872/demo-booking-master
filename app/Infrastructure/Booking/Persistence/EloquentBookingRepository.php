<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Persistence;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingRepository;
use App\Domain\Booking\BookingSlot;
use App\Domain\Booking\Exceptions\BookingNotFoundException;
use App\Domain\Booking\Exceptions\RoomAlreadyBookedException;
use App\Domain\Booking\Exceptions\RoomNotFoundException;
use App\Domain\Booking\Exceptions\UserNotFoundException;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

use function sprintf;
use function str_contains;

final readonly class EloquentBookingRepository implements BookingRepository
{
    public function __construct(
        private DatabaseManager $db,
    ) {}

    public function saveExclusively(Booking $booking): void
    {
        try {
            $this->db->transaction(function () use ($booking): void {
                $this->lockRoom($booking->roomId);

                if ($this->hasOverlap($booking->roomId, $booking->slot)) {
                    throw new RoomAlreadyBookedException('Room is already booked for this time slot.');
                }

                $now = new DateTimeImmutable();

                $this->db->table('bookings')->insert([
                    'id' => $booking->id->toString(),
                    'room_id' => $booking->roomId,
                    'author_id' => $booking->authorId,
                    'starts_at' => $booking->slot->startUtc(),
                    'ends_at' => $booking->slot->endUtc(),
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

        return Booking::restore(
            id: Uuid::fromString((string) $record->id),
            roomId: (string) $record->room_id,
            authorId: (string) $record->author_id,
            slot: BookingSlot::fromUtc(
                startUtc: new DateTimeImmutable((string) $record->starts_at, new DateTimeZone('UTC')),
                endUtc: new DateTimeImmutable((string) $record->ends_at, new DateTimeZone('UTC')),
            ),
        );
    }

    public function deleteExclusively(Booking $booking): void
    {
        $this->db->transaction(function () use ($booking): void {
            $this->lockRoom($booking->roomId);

            $deleted = $this->db->table('bookings')
                ->where('id', $booking->id->toString())
                ->delete();

            if ($deleted === 0) {
                throw new BookingNotFoundException(
                    sprintf('Booking %s not found.', $booking->id->toString()),
                );
            }
        });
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
}