<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Infrastructure\Office\Persistence\Eloquent\Office;
use App\Infrastructure\Room\Persistence\Eloquent\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    protected $model = Room::class;

    public function definition(): array
    {
        return [
            'office_id' => Office::factory(),
            'name' => fake()->unique()->word(),
            'capacity' => fake()->numberBetween(4, 20),
        ];
    }
}
