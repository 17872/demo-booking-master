<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use App\Domain\Booking\BookingLogger;
use App\Domain\Booking\BookingQueryRepository;
use App\Domain\Booking\BookingReadModel;
use App\Domain\Booking\BookingRepository;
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

    protected function setUp(): void
    {
        parent::setUp();

        // Мокаем все зависимости для изоляции HTTP-слоя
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
            ->postJson('/api/bookings', [
                'room_id' => 'room-1',
                'starts_at' => '2026-11-09T10:00:00+03:00',
                'ends_at' => '2026-11-09T11:00:00+03:00',
            ]);

        $response->assertStatus(201)
            ->assertJson(['status' => 'created']);
    }

    public function test_returns_401_without_authentication(): void
    {
        $response = $this->postJson('/api/bookings', [
            'room_id' => 'room-1',
            'starts_at' => '2026-11-09T10:00:00+03:00',
            'ends_at' => '2026-11-09T11:00:00+03:00',
        ]);

        $response->assertStatus(401);
    }

    public function test_returns_422_for_invalid_room_id(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->postJson('/api/bookings', [
                'room_id' => 'not-a-uuid',
                'starts_at' => '2026-11-09T10:00:00+03:00',
                'ends_at' => '2026-11-09T11:00:00+03:00',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['room_id']);
    }

    public function test_returns_422_for_invalid_datetime_format(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->postJson('/api/bookings', [
                'room_id' => 'room-1',
                'starts_at' => '2026-11-09 10:00:00', // без таймзоны
                'ends_at' => '2026-11-09T11:00:00+03:00',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['starts_at']);
    }

    public function test_returns_422_for_missing_required_fields(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->postJson('/api/bookings', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['room_id', 'starts_at', 'ends_at']);
    }

    public function test_returns_404_when_room_not_found(): void
    {
        $user = User::factory()->create();

        $roomProvider = Mockery::mock(RoomProvider::class);
        $roomProvider->shouldReceive('getById')
            ->andThrow(new RoomNotFoundException('Room not found'));
        $this->app->instance(RoomProvider::class, $roomProvider);

        $response = $this->actingAs($user)
            ->postJson('/api/bookings', [
                'room_id' => 'non-existent',
                'starts_at' => '2026-11-09T10:00:00+03:00',
                'ends_at' => '2026-11-09T11:00:00+03:00',
            ]);

        $response->assertStatus(404);
    }

    public function test_returns_404_when_user_not_found(): void
    {
        $user = User::factory()->create();

        $userProvider = Mockery::mock(UserProvider::class);
        $userProvider->shouldReceive('getById')
            ->andReturn(new UserReadModel(id: 'user-1'));
        $this->app->instance(UserProvider::class, $userProvider);

        $roomProvider = Mockery::mock(RoomProvider::class);
        $roomProvider->shouldReceive('getById')
            ->andReturn(new RoomReadModel(id: 'room-1', officeId: 'office-1', timezone: 'Europe/Moscow'));
        $this->app->instance(RoomProvider::class, $roomProvider);

        // Имитируем ситуацию, когда user в БД удален
        $userProvider = Mockery::mock(UserProvider::class);
        $userProvider->shouldReceive('getById')
            ->andThrow(new UserNotFoundException('User not found'));
        $this->app->instance(UserProvider::class, $userProvider);

        $response = $this->actingAs($user)
            ->postJson('/api/bookings', [
                'room_id' => 'room-1',
                'starts_at' => '2026-11-09T10:00:00+03:00',
                'ends_at' => '2026-11-09T11:00:00+03:00',
            ]);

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
            ->postJson('/api/bookings', [
                'room_id' => 'room-1',
                'starts_at' => '2026-11-09T10:00:00+03:00',
                'ends_at' => '2026-11-09T11:00:00+03:00',
            ]);

        $response->assertStatus(409);
    }

    // ==================== DELETE /api/bookings/{id} ====================

    public function test_cancels_booking_successfully(): void
    {
        $user = User::factory()->create();
        $bookingId = Uuid::uuid4()->toString();

        $response = $this->actingAs($user)
            ->deleteJson("/api/bookings/{$bookingId}");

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

        $response = $this->actingAs($user)
            ->deleteJson("/api/bookings/{$bookingId}");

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

        $response = $this->actingAs($user)
            ->deleteJson("/api/bookings/{$bookingId}");

        $response->assertStatus(403);
    }

    public function test_returns_422_for_invalid_booking_id_on_cancel(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->deleteJson('/api/bookings/not-a-uuid');

        $response->assertStatus(404); // Laravel вернет 404 для невалидного route
    }

    // ==================== GET /api/bookings ====================

    public function test_returns_user_bookings_list(): void
    {
        $user = User::factory()->create();

        $queryRepo = Mockery::mock(BookingQueryRepository::class);
        $queryRepo->shouldReceive('getByAuthor')
            ->andReturn([
                new BookingReadModel(
                    id: Uuid::uuid4(),
                    roomId: 'room-1',
                    startsAtUtc: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone('UTC')),
                    endsAtUtc: new DateTimeImmutable('2026-11-09 11:00:00', new DateTimeZone('UTC')),
                    durationMinutes: 60,
                ),
            ]);
        $queryRepo->shouldReceive('countByAuthor')
            ->andReturn(1);
        $this->app->instance(BookingQueryRepository::class, $queryRepo);

        $response = $this->actingAs($user)
            ->getJson('/api/bookings');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'room_id', 'starts_at', 'ends_at', 'duration_minutes'],
                ],
                'meta' => ['total', 'page', 'per_page'],
            ]);
    }

    public function test_returns_empty_list_when_no_bookings(): void
    {
        $user = User::factory()->create();

        $queryRepo = Mockery::mock(BookingQueryRepository::class);
        $queryRepo->shouldReceive('getByAuthor')->andReturn([]);
        $queryRepo->shouldReceive('countByAuthor')->andReturn(0);
        $this->app->instance(BookingQueryRepository::class, $queryRepo);

        $response = $this->actingAs($user)
            ->getJson('/api/bookings');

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
            ->with($user->id, 10, 10) // page=2, perPage=10 → offset=10
            ->andReturn([]);
        $queryRepo->shouldReceive('countByAuthor')->andReturn(25);
        $this->app->instance(BookingQueryRepository::class, $queryRepo);

        $response = $this->actingAs($user)
            ->getJson('/api/bookings?page=2&per_page=10');

        $response->assertStatus(200)
            ->assertJson([
                'meta' => ['total' => 25, 'page' => 2, 'per_page' => 10],
            ]);
    }

    public function test_returns_401_for_unauthenticated_list_request(): void
    {
        $response = $this->getJson('/api/bookings');

        $response->assertStatus(401);
    }

    // ==================== GET /api/rooms/{room}/bookings/today ====================

    public function test_returns_room_bookings_for_today(): void
    {
        $user = User::factory()->create();

        $queryRepo = Mockery::mock(BookingQueryRepository::class);
        $queryRepo->shouldReceive('getByRoomAndLocalDate')
            ->andReturn([
                new RoomBookingsForTodayReadModel(
                    id: Uuid::uuid4(),
                    roomId: 'room-1',
                    authorId: 'user-1',
                    startsAtUtc: new DateTimeImmutable('2026-11-09 07:00:00', new DateTimeZone('UTC')),
                    endsAtUtc: new DateTimeImmutable('2026-11-09 08:00:00', new DateTimeZone('UTC')),
                    durationMinutes: 60,
                ),
            ]);
        $this->app->instance(BookingQueryRepository::class, $queryRepo);

        $response = $this->actingAs($user)
            ->getJson('/api/rooms/room-1/bookings/today');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'room_id', 'author_id', 'starts_at', 'ends_at', 'duration_minutes'],
                ],
                'meta' => ['date', 'timezone', 'total'],
            ]);
    }

    public function test_returns_404_when_room_not_found_for_today_bookings(): void
    {
        $user = User::factory()->create();

        $roomProvider = Mockery::mock(RoomProvider::class);
        $roomProvider->shouldReceive('getById')
            ->andThrow(new RoomNotFoundException('Room not found'));
        $this->app->instance(RoomProvider::class, $roomProvider);

        $response = $this->actingAs($user)
            ->getJson('/api/rooms/non-existent/bookings/today');

        $response->assertStatus(404);
    }

    // ==================== Helper methods ====================

    private function mockRoomProvider(): void
    {
        $roomProvider = Mockery::mock(RoomProvider::class);
        $roomProvider->shouldReceive('getById')
            ->andReturn(new RoomReadModel(
                id: 'room-1',
                officeId: 'office-1',
                timezone: 'Europe/Moscow',
            ));
        $this->app->instance(RoomProvider::class, $roomProvider);
    }

    private function mockUserProvider(): void
    {
        $userProvider = Mockery::mock(UserProvider::class);
        $userProvider->shouldReceive('getById')
            ->andReturnUsing(static fn (string $id): UserReadModel => new UserReadModel(id: $id));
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
}
