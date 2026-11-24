<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Adapters;

use App\Domain\Booking\Exceptions\UserNotFoundException;
use App\Domain\Booking\UserProvider;
use App\Domain\Booking\UserReadModel;
use Illuminate\Database\ConnectionInterface;

use function sprintf;

final readonly class DatabaseUserProvider implements UserProvider
{
    public function __construct(
        private ConnectionInterface $db,
    ) {
    }

    public function getById(string $userId): UserReadModel
    {
        $record = $this->db->table('users')
            ->where('id', $userId)
            ->first();

        if ($record === null) {
            throw new UserNotFoundException(sprintf('User %s not found.', $userId));
        }

        return new UserReadModel(
            id: (string) $record->id,
        );
    }
}
