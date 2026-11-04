<?php

declare(strict_types=1);

namespace App\Domain\Booking\Exceptions;

use DomainException;

final class RoomAlreadyBookedException extends DomainException
{
    private const string MESSAGE = 'The room is already booked';

    public function __construct(string $message = self::MESSAGE, int $code = 0, DomainException $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
