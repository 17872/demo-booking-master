<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Booking\Exceptions\UserNotFoundException;

interface UserProvider
{
    /**
     * @throws UserNotFoundException
     */
    public function getById(string $userId): UserReadModel;
}
