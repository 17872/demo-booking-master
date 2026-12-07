<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Adapters;

use App\Domain\Booking\Exceptions\RoomNotFoundException;
use App\Domain\Booking\RoomProvider;
use App\Domain\Booking\RoomReadModel;
use Illuminate\Database\ConnectionInterface;

use function sprintf;

final readonly class DatabaseRoomProvider implements RoomProvider
{
    public function __construct(
        private ConnectionInterface $db,
    ) {
    }

    public function getById(string $roomId): RoomReadModel
    {
        $record = $this->db->table('rooms')
            ->join('offices', 'offices.id', '=', 'rooms.office_id')
            ->where('rooms.id', $roomId)
            ->select([
                'rooms.id',
                'rooms.office_id',
                'offices.timezone',
            ])
            ->first();

        if ($record === null) {
            throw new RoomNotFoundException(sprintf('Room %s not found.', $roomId));
        }

        return new RoomReadModel(
            id: (string) $record->id,
            officeId: (string) $record->office_id,
            timezone: (string) $record->timezone,
        );
    }
}
