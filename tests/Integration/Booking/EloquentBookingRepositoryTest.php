<?php

declare(strict_types=1);

namespace Tests\Integration\Booking;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingSlot;
use App\Domain\Booking\Exceptions\BookingNotFoundException;
use App\Domain\Booking\Exceptions\RoomAlreadyBookedException;
use App\Infrastructure\Booking\Persistence\EloquentBookingRepository;

use function base_path;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function proc_close;

use Ramsey\Uuid\Uuid;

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
        $this->seedRoom('room-1');
        $this->seedUser('user-1');

        $booking = Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-1',
            userId: 'user-1',
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );

        $this->repository->saveExclusively($booking);

        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_rejects_overlapping_booking(): void
    {
        $this->seedRoom('room-1');
        $this->seedUser('user-1');

        $booking1 = Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-1',
            userId: 'user-1',
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );
        $this->repository->saveExclusively($booking1);

        $booking2 = Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-1',
            userId: 'user-1',
            title: 'test-1',
            slot: $this->createSlot('10:30', '11:30'),
        );

        $this->expectException(RoomAlreadyBookedException::class);

        $this->repository->saveExclusively($booking2);
    }

    public function test_allows_adjacent_bookings(): void
    {
        $this->seedRoom('room-1');
        $this->seedUser('user-1');

        $booking1 = Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-1',
            userId: 'user-1',
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );
        $this->repository->saveExclusively($booking1);

        $booking2 = Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-1',
            userId: 'user-1',
            title: 'test-1',
            slot: $this->createSlot('11:00', '12:00'),
        );

        $this->repository->saveExclusively($booking2);

        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_allows_bookings_for_different_rooms(): void
    {
        $this->seedRoom('room-1');
        $this->seedRoom('room-2');
        $this->seedUser('user-1');

        $booking1 = Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-1',
            userId: 'user-1',
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );
        $this->repository->saveExclusively($booking1);

        $booking2 = Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-2',
            userId: 'user-1',
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );
        $this->repository->saveExclusively($booking2);

        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_deletes_booking(): void
    {
        $this->seedRoom('room-1');
        $this->seedUser('user-1');

        $booking = Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-1',
            userId: 'user-1',
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );
        $this->repository->saveExclusively($booking);

        $this->repository->deleteExclusively($booking);

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_throws_not_found_when_deleting_nonexistent(): void
    {
        $booking = Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-1',
            userId: 'user-1',
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );

        $this->expectException(BookingNotFoundException::class);

        $this->repository->deleteExclusively($booking);
    }

    public function test_get_by_id_returns_restored_booking(): void
    {
        $this->seedRoom('room-1');
        $this->seedUser('user-1');

        $bookingId = Uuid::uuid4();
        $booking = Booking::create(
            id: $bookingId,
            roomId: 'room-1',
            userId: 'user-1',
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );
        $this->repository->saveExclusively($booking);

        $restored = $this->repository->getById($bookingId);

        self::assertSame($bookingId->toString(), $restored->id->toString());
        self::assertSame('room-1', $restored->roomId);
        self::assertSame('user-1', $restored->userId);
        self::assertSame(60, $restored->slot->durationInMinutes());
    }

    public function test_get_by_id_throws_not_found_for_missing_booking(): void
    {
        $this->expectException(BookingNotFoundException::class);

        $this->repository->getById(Uuid::uuid4());
    }

    // ==================== Защита на уровне БД ====================

    public function test_exclusion_constraint_prevents_overlapping_bookings(): void
    {
        $this->seedRoom('room-1');
        $this->seedUser('user-1');
        $this->seedUser('user-2');

        $booking1 = Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-1',
            userId: 'user-1',
            title: 'test-1',
            slot: $this->createSlot('10:00', '11:00'),
        );
        $this->repository->saveExclusively($booking1);

        // Пересекающаяся бронь от другого пользователя — должна быть отклонена
        $booking2 = Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-1',
            userId: 'user-2',
            title: 'test-1',
            slot: $this->createSlot('10:30', '11:30'),
        );

        $this->expectException(RoomAlreadyBookedException::class);

        $this->repository->saveExclusively($booking2);
    }

    // ==================== Параллельные запросы ====================

    public function test_concurrent_requests_only_one_succeeds(): void
    {
        $this->seedRoom('room-1');
        $this->seedUser('user-1');
        $this->seedUser('user-2');

        $scriptPath = base_path('tests/Integration/Booking/Scripts/create_booking.php');

        if (!file_exists($scriptPath)) {
            self::markTestSkipped('Concurrent booking script not found.');
        }

        $process1 = proc_open(
            ['php', $scriptPath, 'user-1', '10:00', '11:00'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes1,
        );

        $process2 = proc_open(
            ['php', $scriptPath, 'user-2', '10:00', '11:00'],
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
        $this->seedRoom('room-1');
        $this->seedUser('user-1');
        $this->seedUser('user-2');

        // Создаём 3 брони для user-1
        foreach (['10:00', '12:00', '14:00'] as $time) {
            $booking = Booking::create(
                id: Uuid::uuid4(),
                roomId: 'room-1',
                userId: 'user-1',
                title: 'test-1',
                slot: $this->createSlot($time, $this->addHour($time)),
            );
            $this->repository->saveExclusively($booking);
        }

        // И 1 бронь для user-2
        $booking = Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-1',
            userId: 'user-2',
            title: 'test-1',
            slot: $this->createSlot('16:00', '17:00'),
        );
        $this->repository->saveExclusively($booking);

        $bookings = $this->repository->getByAuthor('user-1', 10, 0);

        self::assertCount(3, $bookings);
        self::assertSame(3, $this->repository->countByAuthor('user-1'));
    }

    public function test_get_by_author_respects_pagination(): void
    {
        $this->seedRoom('room-1');
        $this->seedUser('user-1');

        foreach (['10:00', '12:00', '14:00'] as $time) {
            $booking = Booking::create(
                id: Uuid::uuid4(),
                roomId: 'room-1',
                userId: 'user-1',
                title: 'test-1',
                slot: $this->createSlot($time, $this->addHour($time)),
            );
            $this->repository->saveExclusively($booking);
        }

        $page1 = $this->repository->getByAuthor('user-1', 2, 0);
        $page2 = $this->repository->getByAuthor('user-1', 2, 2);

        self::assertCount(2, $page1);
        self::assertCount(1, $page2);
    }

    public function test_get_by_room_and_local_date_returns_only_today(): void
    {
        $this->seedRoom('room-1');
        $this->seedUser('user-1');

        $officeTz = new DateTimeZone('Europe/Moscow');
        $localStart = new DateTimeImmutable('2026-11-09 00:00:00', $officeTz);
        $localEnd = new DateTimeImmutable('2026-11-09 23:59:59', $officeTz);

        // Бронь в "сегодня" по Москве
        $booking1 = Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-1',
            userId: 'user-1',
            title: 'test-1',
            slot: BookingSlot::fromClientTimes(
                start: new DateTimeImmutable('2026-11-09 10:00:00', $officeTz),
                end: new DateTimeImmutable('2026-11-09 11:00:00', $officeTz),
                officeTimezone: $officeTz,
            ),
        );
        $this->repository->saveExclusively($booking1);

        // Бронь на "завтра"
        $booking2 = Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-1',
            userId: 'user-1',
            title: 'test-1',
            slot: BookingSlot::fromClientTimes(
                start: new DateTimeImmutable('2026-11-10 10:00:00', $officeTz),
                end: new DateTimeImmutable('2026-11-10 11:00:00', $officeTz),
                officeTimezone: $officeTz,
            ),
        );
        $this->repository->saveExclusively($booking2);

        $bookings = $this->repository->getByRoomAndLocalDate(
            roomId: 'room-1',
            localDateStart: $localStart,
            localDateEnd: $localEnd,
        );

        self::assertCount(1, $bookings);
        self::assertSame($booking1->id->toString(), $bookings[0]->id->toString());
    }

    public function test_get_by_room_and_local_date_sorts_by_start_time(): void
    {
        $this->seedRoom('room-1');
        $this->seedUser('user-1');

        $officeTz = new DateTimeZone('Europe/Moscow');
        $localStart = new DateTimeImmutable('2026-11-09 00:00:00', $officeTz);
        $localEnd = new DateTimeImmutable('2026-11-09 23:59:59', $officeTz);

        // Создаём брони в обратном порядке
        $booking2 = Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-1',
            userId: 'user-1',
            title: 'test-1',
            slot: BookingSlot::fromClientTimes(
                start: new DateTimeImmutable('2026-11-09 14:00:00', $officeTz),
                end: new DateTimeImmutable('2026-11-09 15:00:00', $officeTz),
                officeTimezone: $officeTz,
            ),
        );
        $this->repository->saveExclusively($booking2);

        $booking1 = Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-1',
            userId: 'user-1',
            title: 'test-1',
            slot: BookingSlot::fromClientTimes(
                start: new DateTimeImmutable('2026-11-09 10:00:00', $officeTz),
                end: new DateTimeImmutable('2026-11-09 11:00:00', $officeTz),
                officeTimezone: $officeTz,
            ),
        );
        $this->repository->saveExclusively($booking1);

        $bookings = $this->repository->getByRoomAndLocalDate(
            roomId: 'room-1',
            localDateStart: $localStart,
            localDateEnd: $localEnd,
        );

        self::assertCount(2, $bookings);
        self::assertSame($booking1->id->toString(), $bookings[0]->id->toString());
        self::assertSame($booking2->id->toString(), $bookings[1]->id->toString());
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

    private function seedRoom(string $id): void
    {
        DB::table('rooms')->insert([
            'id' => $id,
            'office_id' => 'office-1',
            'timezone' => 'Europe/Moscow',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function seedUser(string $id): void
    {
        DB::table('users')->insert([
            'id' => $id,
            'name' => "User {$id}",
            'email' => "{$id}@example.com",
            'password' => bcrypt('password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
