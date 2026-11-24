<?php

declare(strict_types=1);

namespace App\Domain\Booking;

final readonly class UserReadModel
{
    public function __construct(
        public string $id,
    ) {
    }
}
