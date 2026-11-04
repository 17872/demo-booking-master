<?php

declare(strict_types=1);

namespace App\Domain\Booking\Exceptions;

use DomainException;

final class BookingNotFoundException extends DomainException
{
    private const string MESSAGE = 'Booking not found';

    public function __construct(string $message = self::MESSAGE, int $code = 0, DomainException $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
