<?php

declare(strict_types=1);

namespace Tests\Feature\Booking;

use App\Infrastructure\Office\Persistence\Eloquent\Office;
use App\Infrastructure\Room\Persistence\Eloquent\Room;
use App\Infrastructure\User\Persistence\Eloquent\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BookingRulesTest extends TestCase
{
    use RefreshDatabase;

    private string $moscowRoomId;
    private string $novosibirskRoomId;
    private User $anna;
    private User $boris;

    protected function setUp(): void
    {
        parent::setUp();

        $moscow = Office::create(['name' => 'Moscow', 'timezone' => 'Europe/Moscow']);
        $novosibirsk = Office::create(['name' => 'Novosibirsk', 'timezone' => 'Asia/Novosibirsk']);

        $this->moscowRoomId = Room::create([
            'office_id' => $moscow->id,
            'name' => 'Arbat',
            'capacity' => 6,
        ])->id;

        $this->novosibirskRoomId = Room::create([
            'office_id' => $novosibirsk->id,
            'name' => 'Ob',
            'capacity' => 8,
        ])->id;

        $this->anna = User::factory()->create(['name' => 'Anna', 'email' => 'anna@example.com']);
        $this->anna->tokens()->create([
            'name' => 'demo',
            'token' => hash('sha256', 'anna-token'),
            'abilities' => ['*'],
        ]);

        $this->boris = User::factory()->create(['name' => 'Boris', 'email' => 'boris@example.com']);
        $this->boris->tokens()->create([
            'name' => 'demo',
            'token' => hash('sha256', 'boris-token'),
            'abilities' => ['*'],
        ]);
    }

    // ==================== Пересечения ====================

    public function test_rejects_overlapping_booking(): void
    {
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'First',
            'starts_at' => '2026-11-09T10:00:00+03:00',
            'ends_at' => '2026-11-09T11:00:00+03:00',
        ])->assertStatus(201);

        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'Overlap',
            'starts_at' => '2026-11-09T10:30:00+03:00',
            'ends_at' => '2026-11-09T11:30:00+03:00',
        ])->assertStatus(409);
    }

    public function test_allows_adjacent_bookings(): void
    {
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'First',
            'starts_at' => '2026-11-09T10:00:00+03:00',
            'ends_at' => '2026-11-09T11:00:00+03:00',
        ])->assertStatus(201);

        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'Adjacent',
            'starts_at' => '2026-11-09T11:00:00+03:00',
            'ends_at' => '2026-11-09T12:00:00+03:00',
        ])->assertStatus(201);
    }

    // ==================== Длительность и шаг ====================

    public function test_rejects_duration_less_than_15_minutes(): void
    {
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'Short',
            'starts_at' => '2026-11-09T10:00:00+03:00',
            'ends_at' => '2026-11-09T10:10:00+03:00',
        ])->assertStatus(422);
    }

    public function test_rejects_duration_more_than_4_hours(): void
    {
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'Long',
            'starts_at' => '2026-11-09T10:00:00+03:00',
            'ends_at' => '2026-11-09T15:00:00+03:00',
        ])->assertStatus(422);
    }

    public function test_rejects_duration_not_multiple_of_15(): void
    {
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'Odd',
            'starts_at' => '2026-11-09T10:00:00+03:00',
            'ends_at' => '2026-11-09T10:20:00+03:00',
        ])->assertStatus(422);
    }

    public function test_accepts_minimum_15_minutes(): void
    {
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'Min',
            'starts_at' => '2026-11-09T10:00:00+03:00',
            'ends_at' => '2026-11-09T10:15:00+03:00',
        ])->assertStatus(201);
    }

    public function test_accepts_maximum_4_hours(): void
    {
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'Max',
            'starts_at' => '2026-11-09T10:00:00+03:00',
            'ends_at' => '2026-11-09T14:00:00+03:00',
        ])->assertStatus(201);
    }

    // ==================== Выравнивание времени ====================

    public function test_rejects_start_time_not_aligned_to_15_minutes(): void
    {
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'Misaligned',
            'starts_at' => '2026-11-09T10:07:00+03:00',
            'ends_at' => '2026-11-09T11:00:00+03:00',
        ])->assertStatus(422);
    }

    public function test_rejects_time_with_seconds(): void
    {
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'Seconds',
            'starts_at' => '2026-11-09T10:00:30+03:00',
            'ends_at' => '2026-11-09T11:00:00+03:00',
        ])->assertStatus(422);
    }

    // ==================== Рабочее время офиса ====================

    public function test_rejects_booking_before_working_hours(): void
    {
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'Early',
            'starts_at' => '2026-11-09T08:45:00+03:00',
            'ends_at' => '2026-11-09T09:45:00+03:00',
        ])->assertStatus(422);
    }

    public function test_rejects_booking_after_working_hours(): void
    {
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'Late',
            'starts_at' => '2026-11-09T19:00:00+03:00',
            'ends_at' => '2026-11-09T20:15:00+03:00',
        ])->assertStatus(422);
    }

    public function test_accepts_booking_at_working_hours_boundaries(): void
    {
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'Start',
            'starts_at' => '2026-11-09T09:00:00+03:00',
            'ends_at' => '2026-11-09T10:00:00+03:00',
        ])->assertStatus(201);

        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'End',
            'starts_at' => '2026-11-09T19:00:00+03:00',
            'ends_at' => '2026-11-09T20:00:00+03:00',
        ])->assertStatus(201);
    }

    // ==================== Разные часовые пояса клиента ====================

    public function test_accepts_moscow_booking_with_utc_offset(): void
    {
        // 2026-11-09T07:00:00Z = 10:00 MSK (UTC+3)
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'UTC',
            'starts_at' => '2026-11-09T07:00:00Z',
            'ends_at' => '2026-11-09T08:00:00Z',
        ])->assertStatus(201);
    }

    public function test_rejects_moscow_booking_outside_hours_when_sent_in_different_offset(): void
    {
        // 2026-11-09T10:00:00+07:00 = 06:00 MSK — до начала рабочего дня
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'Wrong offset',
            'starts_at' => '2026-11-09T10:00:00+07:00',
            'ends_at' => '2026-11-09T11:00:00+07:00',
        ])->assertStatus(422);
    }

    // ==================== Второй офис: Новосибирск ====================

    public function test_novosibirsk_office_respects_local_working_hours(): void
    {
        // 10:00+07:00 = 10:00 по местному времени Новосибирска
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->novosibirskRoomId,
            'title' => 'NSK morning',
            'starts_at' => '2026-11-09T10:00:00+07:00',
            'ends_at' => '2026-11-09T11:00:00+07:00',
        ])->assertStatus(201);

        // 20:15+07:00 = 20:15 по местному — после окончания рабочего дня
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->novosibirskRoomId,
            'title' => 'NSK late',
            'starts_at' => '2026-11-09T20:15:00+07:00',
            'ends_at' => '2026-11-09T21:00:00+07:00',
        ])->assertStatus(422);
    }

    // ==================== Авторство ====================

    public function test_only_author_can_cancel_booking(): void
    {
        $response = $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'Annas meeting',
            'starts_at' => '2026-11-09T10:00:00+03:00',
            'ends_at' => '2026-11-09T11:00:00+03:00',
        ]);
        $response->assertStatus(201);

        // Получаем ID брони из базы
        $bookingId = \App\Infrastructure\Booking\Persistence\Eloquent\Booking::query()
            ->orderByDesc('created_at')
            ->first()
            ->id;

        // Борис (не автор) пытается отменить
        $this->asBoris()->deleteJson("/api/bookings/{$bookingId}")
            ->assertStatus(403);

        // Анна (автор) отменяет
        $this->asAnna()->deleteJson("/api/bookings/{$bookingId}")
            ->assertStatus(204);
    }

    // ==================== Выходные — НЕ должны блокировать бронь ====================

    public function test_allows_booking_on_saturday(): void
    {
        // 2026-11-07 — суббота
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'Weekend',
            'starts_at' => '2026-11-07T10:00:00+03:00',
            'ends_at' => '2026-11-07T11:00:00+03:00',
        ])->assertStatus(201);
    }

    public function test_allows_booking_on_sunday(): void
    {
        // 2026-11-08 — воскресенье
        $this->asAnna()->postJson('/api/bookings', [
            'room_id' => $this->moscowRoomId,
            'title' => 'Weekend',
            'starts_at' => '2026-11-08T10:00:00+03:00',
            'ends_at' => '2026-11-08T11:00:00+03:00',
        ])->assertStatus(201);
    }

    // ==================== Helpers ====================

    private function asAnna(): static
    {
        return $this->actingAs($this->anna);
    }

    private function asBoris(): static
    {
        return $this->actingAs($this->boris);
    }
}
