<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingLogger;
use App\Domain\Booking\BookingQueryRepository;
use App\Domain\Booking\BookingReadModel;
use App\Domain\Booking\BookingRepository;
use App\Domain\Booking\BookingSlot;
use App\Domain\Booking\Exceptions\BookingNotFoundException;
use App\Domain\Booking\Exceptions\NotBookingAuthorException;
use App\Domain\Booking\Exceptions\RoomAlreadyBookedException;
use App\Domain\Booking\Exceptions\RoomNotFoundException;
use App\Domain\Booking\Exceptions\UserNotFoundException;
use App\Domain\Booking\OfficeSchedule;
use App\Domain\Booking\RoomBookingsForTodayReadModel;
use App\Domain\Booking\RoomProvider;
use App\Domain\Booking\RoomReadModel;
use App\Domain\Booking\UserProvider;
use App\Domain\Booking\UserReadModel;
use App\Infrastructure\User\Persistence\Eloquent\User;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Ramsey\Uuid\Uuid;
use Tests\TestCase;

final class BookingControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string DEFAULT_OFFICE_TZ = 'Europe/Moscow';

    protected function setUp(): void
    {
        parent::setUp();

        $this->mockRoomProvider();
        $this->mockUserProvider();
        $this->mockBookingRepository();
        $this->mockBookingQueryRepository();
        $this->mockOfficeSchedule();
        $this->mockBookingLogger();
    }

    // ==================== POST /api/bookings ====================

    public function test_creates_booking_successfully(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->postJson('/api/bookings', $this->validBookingPayload());

        $response->assertStatus(201)
            ->assertJson(['status' => 'created']);
    }

    public function test_returns_401_without_authentication(): void
    {
        $response = $this->postJson('/api/bookings', $this->validBookingPayload());

        $response->assertStatus(401);
    }

    public function test_returns_422_for_invalid_room_id(): void
    {
        $user = User::factory()->create();
        $payload = $this->validBookingPayload(['room_id' => 'not-a-uuid']);

        $response = $this->actingAs($user)->postJson('/api/bookings', $payload);

        $response->assertStatus(422)->assertJsonValidationErrors(['room_id']);
    }

    public function test_returns_422_for_invalid_datetime_format(): void
    {
        $user = User::factory()->create();
        $payload = $this->validBookingPayload(['starts_at' => '2026-11-09 10:00:00']);

        $response = $this->actingAs($user)->postJson('/api/bookings', $payload);

        $response->assertStatus(422)->assertJsonValidationErrors(['starts_at']);
    }

    public function test_returns_422_for_missing_required_fields(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/bookings', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['room_id', 'title', 'starts_at', 'ends_at']);
    }

    public function test_returns_422_when_office_is_closed(): void
    {
        $user = User::factory()->create();

        $schedule = Mockery::mock(OfficeSchedule::class);
        $schedule->shouldReceive('isWorkingDay')->andReturn(false);
        $this->app->instance(OfficeSchedule::class, $schedule);

        $response = $this->actingAs($user)
            ->postJson('/api/bookings', $this->validBookingPayload());

        $response->assertStatus(422);
    }

    public function test_returns_404_when_room_not_found(): void
    {
        $user = User::factory()->create();
        $this->mockRoomProviderToThrow(new RoomNotFoundException('Room not found'));

        $response = $this->actingAs($user)
            ->postJson('/api/bookings', $this->validBookingPayload());

        $response->assertStatus(404);
    }

    public function test_returns_404_when_user_not_found(): void
    {
        $user = User::factory()->create();
        $this->mockUserProviderToThrow(new UserNotFoundException('User not found'));

        $response = $this->actingAs($user)
            ->postJson('/api/bookings', $this->validBookingPayload());

        $response->assertStatus(404);
    }

    public function test_returns_409_when_room_already_booked(): void
    {
        $user = User::factory()->create();

        $bookingRepo = Mockery::mock(BookingRepository::class);
        $bookingRepo->shouldReceive('saveExclusively')
            ->andThrow(new RoomAlreadyBookedException('Room is busy'));
        $this->app->instance(BookingRepository::class, $bookingRepo);

        $response = $this->actingAs($user)
            ->postJson('/api/bookings', $this->validBookingPayload());

        $response->assertStatus(409);
    }

    // ==================== DELETE /api/bookings/{id} ====================

    public function test_cancels_booking_successfully(): void
    {
        $user = User::factory()->create();
        $bookingId = Uuid::uuid4()->toString();
        $booking = $this->createTestBooking($user, $bookingId);

        $bookingRepo = Mockery::mock(BookingRepository::class);
        $bookingRepo->shouldReceive('getById')->andReturn($booking);
        $bookingRepo->shouldReceive('deleteExclusively')->once()->andReturnNull();
        $this->app->instance(BookingRepository::class, $bookingRepo);

        $response = $this->actingAs($user)->deleteJson("/api/bookings/{$bookingId}");

        $response->assertStatus(204);
    }

    public function test_returns_404_when_booking_not_found_on_cancel(): void
    {
        $user = User::factory()->create();
        $bookingId = Uuid::uuid4()->toString();

        $bookingRepo = Mockery::mock(BookingRepository::class);
        $bookingRepo->shouldReceive('getById')
            ->andThrow(new BookingNotFoundException('Not found'));
        $this->app->instance(BookingRepository::class, $bookingRepo);

        $response = $this->actingAs($user)->deleteJson("/api/bookings/{$bookingId}");

        $response->assertStatus(404);
    }

    public function test_returns_403_when_non_author_tries_to_cancel(): void
    {
        $user = User::factory()->create();
        $bookingId = Uuid::uuid4()->toString();

        $bookingRepo = Mockery::mock(BookingRepository::class);
        $bookingRepo->shouldReceive('getById')
            ->andThrow(new NotBookingAuthorException('Not the author'));
        $this->app->instance(BookingRepository::class, $bookingRepo);

        $response = $this->actingAs($user)->deleteJson("/api/bookings/{$bookingId}");

        $response->assertStatus(403);
    }

    public function test_returns_422_for_invalid_booking_id_on_cancel(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->deleteJson('/api/bookings/not-a-uuid');

        $response->assertStatus(422)->assertJsonValidationErrors(['booking_id']);
    }

    // ==================== GET /api/bookings ====================

    public function test_returns_user_bookings_list(): void
    {
        $user = User::factory()->create();
        $this->mockQueryRepositoryWithBookings(count: 1);

        $response = $this->actingAs($user)->getJson('/api/bookings');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [['id', 'room_id', 'starts_at', 'ends_at', 'duration_minutes']],
                'meta' => ['total', 'page', 'per_page'],
            ]);
    }

    public function test_returns_empty_list_when_no_bookings(): void
    {
        $user = User::factory()->create();
        $this->mockQueryRepositoryWithBookings(count: 0);

        $response = $this->actingAs($user)->getJson('/api/bookings');

        $response->assertStatus(200)
            ->assertJson([
                'data' => [],
                'meta' => ['total' => 0, 'page' => 1, 'per_page' => 20],
            ]);
    }

    public function test_supports_pagination(): void
    {
        $user = User::factory()->create();

        $queryRepo = Mockery::mock(BookingQueryRepository::class);
        $queryRepo->shouldReceive('getByAuthor')
            ->with($user->id, 10, 10)
            ->andReturn([]);
        $queryRepo->shouldReceive('countByAuthor')->andReturn(25);
        $this->app->instance(BookingQueryRepository::class, $queryRepo);

        $response = $this->actingAs($user)->getJson('/api/bookings?page=2&per_page=10');

        $response->assertStatus(200)
            ->assertJson(['meta' => ['total' => 25, 'page' => 2, 'per_page' => 10]]);
    }

    public function test_returns_401_for_unauthenticated_list_request(): void
    {
        $this->getJson('/api/bookings')->assertStatus(401);
    }

    // ==================== GET /api/rooms/{room}/bookings/today ====================

    public function test_returns_room_bookings_for_today(): void
    {
        $user = User::factory()->create();
        $roomId = Uuid::uuid4()->toString();

        $queryRepo = Mockery::mock(BookingQueryRepository::class);
        $queryRepo->shouldReceive('getByRoomAndLocalDate')->andReturn([
            new RoomBookingsForTodayReadModel(
                id: Uuid::uuid4(),
                roomId: $roomId,
                userId: $user->id,
                startsAtUtc: new DateTimeImmutable('2026-11-09 07:00:00', new DateTimeZone('UTC')),
                endsAtUtc: new DateTimeImmutable('2026-11-09 08:00:00', new DateTimeZone('UTC')),
                durationMinutes: 60,
            ),
        ]);
        $this->app->instance(BookingQueryRepository::class, $queryRepo);

        $response = $this->actingAs($user)->getJson("/api/rooms/{$roomId}/bookings/today");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [['id', 'room_id', 'user_id', 'starts_at', 'ends_at', 'duration_minutes']],
                'meta' => ['date', 'timezone', 'total'],
            ]);
    }

    public function test_returns_404_when_room_not_found_for_today_bookings(): void
    {
        $user = User::factory()->create();
        $roomId = Uuid::uuid4()->toString();

        $this->mockRoomProviderToThrow(new RoomNotFoundException('Room not found'));

        $response = $this->actingAs($user)->getJson("/api/rooms/{$roomId}/bookings/today");

        $response->assertStatus(404);
    }

    // ==================== Helper methods ====================

    /**
     * Формирует валидный HTTP-payload для создания бронирования.
     * Поддерживает переопределение отдельных полей через $overrides.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function validBookingPayload(array $overrides = []): array
    {
        return array_merge([
            'room_id' => Uuid::uuid4()->toString(),
            'title' => 'Планерка команды',
            'starts_at' => '2026-11-09T10:00:00+03:00',
            'ends_at' => '2026-11-09T11:00:00+03:00',
        ], $overrides);
    }

    /**
     * Создает реальный доменный объект Booking через именованный конструктор.
     * Используется в тестах, где важно иметь валидную, неизменяемую сущность.
     */
    private function createTestBooking(User $user, string $bookingIdString): Booking
    {
        $tz = new DateTimeZone(self::DEFAULT_OFFICE_TZ);
        $slot = BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 10:00:00', $tz),
            end: new DateTimeImmutable('2026-11-09 11:00:00', $tz),
            officeTimezone: $tz,
        );

        return Booking::reconstitute(
            id: Uuid::fromString($bookingIdString),
            roomId: Uuid::uuid4()->toString(),
            userId: $user->id,
            title: 'Тестовая встреча',
            slot: $slot,
        );
    }

    /**
     * "Умный" мок: возвращает комнату ровно с тем ID, который был запрошен у провайдера.
     * Это гарантирует консистентность данных между контроллером и доменом.
     */
    private function mockRoomProvider(): void
    {
        $roomProvider = Mockery::mock(RoomProvider::class);
        $roomProvider->shouldReceive('getById')
            ->andReturnUsing(static function (string $requestedId): RoomReadModel {
                return new RoomReadModel(
                    id: $requestedId,
                    officeId: Uuid::uuid4()->toString(),
                    timezone: self::DEFAULT_OFFICE_TZ,
                );
            });
        $this->app->instance(RoomProvider::class, $roomProvider);
    }

    private function mockUserProvider(): void
    {
        $userProvider = Mockery::mock(UserProvider::class);
        $userProvider->shouldReceive('getById')
            ->andReturnUsing(static fn (string $requestedId): UserReadModel => new UserReadModel(id: $requestedId));
        $this->app->instance(UserProvider::class, $userProvider);
    }

    private function mockBookingRepository(): void
    {
        $bookingRepo = Mockery::mock(BookingRepository::class);
        $bookingRepo->shouldReceive('saveExclusively')->andReturnNull();
        $bookingRepo->shouldReceive('deleteExclusively')->andReturnNull();
        $this->app->instance(BookingRepository::class, $bookingRepo);
    }

    private function mockBookingQueryRepository(): void
    {
        $queryRepo = Mockery::mock(BookingQueryRepository::class);
        $queryRepo->shouldReceive('getByAuthor')->andReturn([]);
        $queryRepo->shouldReceive('countByAuthor')->andReturn(0);
        $this->app->instance(BookingQueryRepository::class, $queryRepo);
    }

    private function mockOfficeSchedule(): void
    {
        $schedule = Mockery::mock(OfficeSchedule::class);
        $schedule->shouldReceive('isWorkingDay')->andReturn(true);
        $this->app->instance(OfficeSchedule::class, $schedule);
    }

    private function mockBookingLogger(): void
    {
        $logger = Mockery::mock(BookingLogger::class);
        $logger->shouldReceive('logCreated')->andReturnNull();
        $logger->shouldReceive('logCancelled')->andReturnNull();
        $this->app->instance(BookingLogger::class, $logger);
    }

    private function mockRoomProviderToThrow(\Throwable $exception): void
    {
        $roomProvider = Mockery::mock(RoomProvider::class);
        $roomProvider->shouldReceive('getById')->andThrow($exception);
        $this->app->instance(RoomProvider::class, $roomProvider);
    }

    private function mockUserProviderToThrow(\Throwable $exception): void
    {
        $userProvider = Mockery::mock(UserProvider::class);
        $userProvider->shouldReceive('getById')->andThrow($exception);
        $this->app->instance(UserProvider::class, $userProvider);
    }

    private function mockQueryRepositoryWithBookings(int $count): void
    {
        $bookings = $count > 0
            ? [
                new BookingReadModel(
                    id: Uuid::uuid4(),
                    roomId: Uuid::uuid4()->toString(),
                    startsAtUtc: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone('UTC')),
                    endsAtUtc: new DateTimeImmutable('2026-11-09 11:00:00', new DateTimeZone('UTC')),
                    durationMinutes: 60,
                ),
            ]
            : [];

        $queryRepo = Mockery::mock(BookingQueryRepository::class);
        $queryRepo->shouldReceive('getByAuthor')->andReturn($bookings);
        $queryRepo->shouldReceive('countByAuthor')->andReturn($count);
        $this->app->instance(BookingQueryRepository::class, $queryRepo);
    }
}
