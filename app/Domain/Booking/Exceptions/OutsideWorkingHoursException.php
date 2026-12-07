<?php

declare(strict_types=1);

namespace App\Domain\Booking\Exceptions;

use DomainException;

final class OutsideWorkingHoursException extends DomainException
{
}
