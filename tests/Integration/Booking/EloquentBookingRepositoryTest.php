<?php

declare(strict_types=1);

namespace Tests\Integration\Booking;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingSlot;
use App\Domain\Booking\Exceptions\BookingNotFoundException;
use App\Domain\Booking\Exceptions\RoomAlreadyBookedException;
use App\Infrastructure\Booking\Persistence\Eloquent\EloquentBookingRepository;

use function base_path;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function proc_close;

use Ramsey\Uuid\Uuid;

use function sprintf;
use function stream_get_contents;

use Tests\TestCase;

use function trim;

final class EloquentBookingRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private EloquentBookingRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new EloquentBookingRepository(DB::connection());
    }

    // ==================== Базовые операции ====================

    public function test_saves_booking_successfully(): void
    {
        $roomId = $this->seedRoom();
        $userId = $this->seedUser();

        $booking = Booking::reconstitute(
            id: Uuid::uuid4(),
            roomId: $roomId,
            userId: $userId,
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );

        $this->repository->saveExclusively($booking);

        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_rejects_overlapping_booking(): void
    {
        $roomId = $this->seedRoom();
        $userId = $this->seedUser();

        $booking1 = Booking::reconstitute(
            id: Uuid::uuid4(),
            roomId: $roomId,
            userId: $userId,
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );
        $this->repository->saveExclusively($booking1);

        $booking2 = Booking::reconstitute(
            id: Uuid::uuid4(),
            roomId: $roomId,
            userId: $userId,
            title: 'test-1',
            slot: $this->createSlot('10:30', '11:30'),
        );

        $this->expectException(RoomAlreadyBookedException::class);
        $this->repository->saveExclusively($booking2);
    }

    public function test_allows_adjacent_bookings(): void
    {
        $roomId = $this->seedRoom();
        $userId = $this->seedUser();

        $booking1 = Booking::reconstitute(
            id: Uuid::uuid4(),
            roomId: $roomId,
            userId: $userId,
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );
        $this->repository->saveExclusively($booking1);

        $booking2 = Booking::reconstitute(
            id: Uuid::uuid4(),
            roomId: $roomId,
            userId: $userId,
            title: 'test-1',
            slot: $this->createSlot('11:00', '12:00'),
        );
        $this->repository->saveExclusively($booking2);

        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_allows_bookings_for_different_rooms(): void
    {
        $roomId1 = $this->seedRoom();
        $roomId2 = $this->seedRoom();
        $userId = $this->seedUser();

        $booking1 = Booking::reconstitute(
            id: Uuid::uuid4(),
            roomId: $roomId1,
            userId: $userId,
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );
        $this->repository->saveExclusively($booking1);

        $booking2 = Booking::reconstitute(
            id: Uuid::uuid4(),
            roomId: $roomId2,
            userId: $userId,
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );
        $this->repository->saveExclusively($booking2);

        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_deletes_booking(): void
    {
        $roomId = $this->seedRoom();
        $userId = $this->seedUser();

        $booking = Booking::reconstitute(
            id: Uuid::uuid4(),
            roomId: $roomId,
            userId: $userId,
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );

        $this->repository->saveExclusively($booking);
        $this->repository->deleteExclusively($booking);

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_throws_not_found_when_deleting_nonexistent(): void
    {
        $booking = Booking::reconstitute(
            id: Uuid::uuid4(),
            roomId: Uuid::uuid4()->toString(),
            userId: Uuid::uuid4()->toString(),
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );

        $this->expectException(BookingNotFoundException::class);
        $this->repository->deleteExclusively($booking);
    }

    public function test_get_by_id_returns_restored_booking(): void
    {
        $roomId = $this->seedRoom();
        $userId = $this->seedUser();
        $bookingId = Uuid::uuid4();

        $booking = Booking::reconstitute(
            id: $bookingId,
            roomId: $roomId,
            userId: $userId,
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );

        $this->repository->saveExclusively($booking);

        $restored = $this->repository->getById($bookingId);

        self::assertSame($bookingId->toString(), $restored->getId()->toString());
        self::assertSame($roomId, $restored->getRoomId());
        self::assertSame($userId, $restored->getUserId());
        self::assertSame(60, $restored->getSlot()->durationInMinutes());
    }

    public function test_get_by_id_throws_not_found_for_missing_booking(): void
    {
        $this->expectException(BookingNotFoundException::class);
        $this->repository->getById(Uuid::uuid4());
    }

    // ==================== Защита на уровне БД ====================

    public function test_exclusion_constraint_prevents_overlapping_bookings(): void
    {
        $roomId = $this->seedRoom();
        $userId1 = $this->seedUser();
        $userId2 = $this->seedUser();

        $booking1 = Booking::reconstitute(
            id: Uuid::uuid4(),
            roomId: $roomId,
            userId: $userId1,
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );
        $this->repository->saveExclusively($booking1);

        $booking2 = Booking::reconstitute(
            id: Uuid::uuid4(),
            roomId: $roomId,
            userId: $userId2,
            title: 'test-1',
            slot: $this->createSlot('10:30', '11:30'),
        );

        $this->expectException(RoomAlreadyBookedException::class);
        $this->repository->saveExclusively($booking2);
    }

    // ==================== Параллельные запросы ====================

    public function test_concurrent_requests_only_one_succeeds(): void
    {
        $roomId = $this->seedRoom();
        $userId1 = $this->seedUser();
        $userId2 = $this->seedUser();

        $scriptPath = base_path('tests/Integration/Booking/Scripts/create_booking.php');
        if (!file_exists($scriptPath)) {
            self::markTestSkipped('Concurrent booking script not found.');
        }

        $process1 = proc_open(
            ['php', $scriptPath, $userId1, $roomId, '10:00', '11:00'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes1,
        );
        $process2 = proc_open(
            ['php', $scriptPath, $userId2, $roomId, '10:00', '11:00'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes2,
        );

        self::assertIsResource($process1);
        self::assertIsResource($process2);

        $output1 = trim((string) stream_get_contents($pipes1[1]));
        $output2 = trim((string) stream_get_contents($pipes2[1]));

        proc_close($process1);
        proc_close($process2);

        $results = [$output1, $output2];

        self::assertContains('OK', $results, 'Один запрос должен успешно создать бронь');
        self::assertContains('CONFLICT', $results, 'Второй запрос должен получить конфликт');

        $this->assertDatabaseCount('bookings', 1);
    }

    // ==================== Запросы (чтение) ====================

    public function test_get_by_author_returns_paginated_bookings(): void
    {
        $roomId = $this->seedRoom();
        $userId1 = $this->seedUser();
        $this->seedUser();

        foreach (['10:00', '12:00', '14:00'] as $time) {
            $booking = Booking::reconstitute(
                id: Uuid::uuid4(),
                roomId: $roomId,
                userId: $userId1,
                title: 'test-1',
                slot: $this->createSlot($time, $this->addHour($time)),
            );
            $this->repository->saveExclusively($booking);
        }

        $bookings = $this->repository->getByAuthor($userId1, 10, 0);

        self::assertCount(3, $bookings);
        self::assertSame(3, $this->repository->countByAuthor($userId1));
    }

    public function test_get_by_author_respects_pagination(): void
    {
        $roomId = $this->seedRoom();
        $userId = $this->seedUser();

        foreach (['10:00', '12:00', '14:00'] as $time) {
            $booking = Booking::reconstitute(
                id: Uuid::uuid4(),
                roomId: $roomId,
                userId: $userId,
                title: 'test-1',
                slot: $this->createSlot($time, $this->addHour($time)),
            );
            $this->repository->saveExclusively($booking);
        }

        $page1 = $this->repository->getByAuthor($userId, 2, 0);
        $page2 = $this->repository->getByAuthor($userId, 2, 2);

        self::assertCount(2, $page1);
        self::assertCount(1, $page2);
    }

    public function test_get_by_room_and_local_date_returns_only_today(): void
    {
        $roomId = $this->seedRoom();
        $userId = $this->seedUser();

        $officeTz = new DateTimeZone('Europe/Moscow');
        $localStart = new DateTimeImmutable('2026-11-09 00:00:00', $officeTz);
        $localEnd = $localStart->modify('+1 day');

        $booking1 = Booking::reconstitute(
            id: Uuid::uuid4(),
            roomId: $roomId,
            userId: $userId,
            title: 'test-1',
            slot: BookingSlot::fromClientTimes(
                start: new DateTimeImmutable('2026-11-09 10:00:00', $officeTz),
                end: new DateTimeImmutable('2026-11-09 11:00:00', $officeTz),
                officeTimezone: $officeTz,
            ),
        );
        $this->repository->saveExclusively($booking1);

        $booking2 = Booking::reconstitute(
            id: Uuid::uuid4(),
            roomId: $roomId,
            userId: $userId,
            title: 'test-1',
            slot: BookingSlot::fromClientTimes(
                start: new DateTimeImmutable('2026-11-10 10:00:00', $officeTz),
                end: new DateTimeImmutable('2026-11-10 11:00:00', $officeTz),
                officeTimezone: $officeTz,
            ),
        );
        $this->repository->saveExclusively($booking2);

        $bookings = $this->repository->getByRoomAndLocalDate(
            roomId: $roomId,
            localDateStart: $localStart,
            localDateEnd: $localEnd,
        );

        self::assertCount(1, $bookings);
        self::assertSame($booking1->getId()->toString(), $bookings[0]->id->toString());
    }

    public function test_get_by_room_and_local_date_sorts_by_start_time(): void
    {
        $roomId = $this->seedRoom();
        $userId = $this->seedUser();

        $officeTz = new DateTimeZone('Europe/Moscow');
        $localStart = new DateTimeImmutable('2026-11-09 00:00:00', $officeTz);
        $localEnd = $localStart->modify('+1 day');

        $booking2 = Booking::reconstitute(
            id: Uuid::uuid4(),
            roomId: $roomId,
            userId: $userId,
            title: 'test-1',
            slot: BookingSlot::fromClientTimes(
                start: new DateTimeImmutable('2026-11-09 14:00:00', $officeTz),
                end: new DateTimeImmutable('2026-11-09 15:00:00', $officeTz),
                officeTimezone: $officeTz,
            ),
        );
        $this->repository->saveExclusively($booking2);

        $booking1 = Booking::reconstitute(
            id: Uuid::uuid4(),
            roomId: $roomId,
            userId: $userId,
            title: 'test-1',
            slot: BookingSlot::fromClientTimes(
                start: new DateTimeImmutable('2026-11-09 10:00:00', $officeTz),
                end: new DateTimeImmutable('2026-11-09 11:00:00', $officeTz),
                officeTimezone: $officeTz,
            ),
        );
        $this->repository->saveExclusively($booking1);

        $bookings = $this->repository->getByRoomAndLocalDate(
            roomId: $roomId,
            localDateStart: $localStart,
            localDateEnd: $localEnd,
        );

        self::assertCount(2, $bookings);
        self::assertSame($booking1->getId()->toString(), $bookings[0]->id->toString());
        self::assertSame($booking2->getId()->toString(), $bookings[1]->id->toString());
    }

    // ==================== Helpers ====================

    private function createSlot(string $startTime, string $endTime): BookingSlot
    {
        $tz = new DateTimeZone('Europe/Moscow');

        return BookingSlot::fromClientTimes(
            start: new DateTimeImmutable("2026-11-09 {$startTime}:00", $tz),
            end: new DateTimeImmutable("2026-11-09 {$endTime}:00", $tz),
            officeTimezone: $tz,
        );
    }

    private function addHour(string $time): string
    {
        $parts = explode(':', $time);
        $hour = ((int) $parts[0] + 1) % 24;

        return sprintf('%02d:%s', $hour, $parts[1]);
    }

    private function seedRoom(): string
    {
        $officeId = Uuid::uuid4()->toString();
        $roomId = Uuid::uuid4()->toString();

        DB::table('offices')->insert([
            'id' => $officeId,
            'name' => 'Test Office',
            'timezone' => 'Europe/Moscow',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('rooms')->insert([
            'id' => $roomId,
            'office_id' => $officeId,
            'name' => "Room {$roomId}",
            'capacity' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $roomId;
    }

    private function seedUser(): string
    {
        $userId = Uuid::uuid4()->toString();

        DB::table('users')->insert([
            'id' => $userId,
            'name' => "User {$userId}",
            'email' => "{$userId}@example.com",
            'password' => bcrypt('password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $userId;
    }
}
