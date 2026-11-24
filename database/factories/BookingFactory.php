<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Infrastructure\Booking\Persistence\Eloquent\Booking;
use App\Infrastructure\Room\Persistence\Eloquent\Room;
use App\Infrastructure\User\Persistence\Eloquent\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    protected $model = Booking::class;

    public function definition(): array
    {
        $startsAt = now()->addDay()->setTime(10, 0);

        return [
            'room_id' => Room::factory(),
            'user_id' => User::factory(),
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHour(),
            'title' => fake()->sentence(3),
        ];
    }
}
