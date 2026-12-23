<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Columns;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class Time extends Date
{
    protected ?string $format = NumberFormat::FORMAT_DATE_TIME4;

    protected bool $time = true;

    protected function parse(string $text): Carbon
    {
        // A time without a date gets the day that serials below 1 are read as.
        if (preg_match('~^\d{1,2}:\d{2}~', $text)) {
            $text = '1970-01-01 ' . $text;
        }

        return parent::parse($text);
    }
}
