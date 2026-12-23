<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Exceptions;

use Throwable;
use UnexpectedValueException;

final class InvalidDateException extends UnexpectedValueException implements LaravelExcelException
{
    public static function inColumn(string $title, string $value, ?Throwable $previous = null): InvalidDateException
    {
        return new self(sprintf(
            'Could not read "%s" in column [%s] as a date. Numeric dates must be in year-month-day order or in the order of the column\'s format.',
            $value,
            $title
        ), 0, $previous);
    }
}
