<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Infrastructure\Office\Persistence\Eloquent\Office;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Office>
 */
class OfficeFactory extends Factory
{
    protected $model = Office::class;

    public function definition(): array
    {
        return [
            'name' => 'Москва',
            'timezone' => 'Europe/Moscow',
        ];
    }

    public function novosibirsk(): static
    {
        return $this->state(fn () => [
            'name' => 'Новосибирск',
            'timezone' => 'Asia/Novosibirsk',
        ]);
    }
}
