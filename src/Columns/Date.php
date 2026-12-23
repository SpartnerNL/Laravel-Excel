<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Columns;

use Carbon\Carbon;
use Carbon\Exceptions\InvalidFormatException;
use DateTimeInterface;
use Maatwebsite\Excel\Exceptions\InvalidDateException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class Date extends Column
{
    protected ?string $type = DataType::TYPE_NUMERIC;

    protected ?string $format = NumberFormat::FORMAT_DATE_DDMMYYYY;

    protected bool $time = false;

    protected function toExcelValue(mixed $value): int|float
    {
        // If the value is a number, the user most likely
        // converted the date to an Excel serial themselves.
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if ($value instanceof DateTimeInterface) {
            return ExcelDate::dateTimeToExcel($value);
        }

        return (float) ExcelDate::stringToExcel((string) $value);
    }

    protected function cast(mixed $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        $date = is_numeric($value)
            ? Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))
            : $this->parse(trim((string) $value));

        if (!$this->time) {
            $date->setTime(0, 0);
        }

        return $date;
    }

    /**
     * @throws InvalidDateException
     */
    protected function parse(string $text): Carbon
    {
        $date = $text;

        // PHP picks the order of day and month by separator, so 05/01/2024 and
        // 05-01-2024 would be different dates. The column's format decides instead.
        if (preg_match('~(?<!\d)(\d+)([/.-])(\d+)\2(\d+)(?!\d)~', $text, $matches)) {
            $order = strlen($matches[1]) === 4 ? 'ymd' : $this->dateOrder();
            $parts = array_combine(str_split($order), [$matches[1], $matches[3], $matches[4]]);
            $year  = (int) $parts['y'];

            if (strlen($parts['y']) === 2) {
                $year += $year < 70 ? 2000 : 1900;
            }

            if ($year < 1000 || !checkdate((int) $parts['m'], (int) $parts['d'], $year)) {
                throw InvalidDateException::inColumn($this->title, $text);
            }

            $date = str_replace($matches[0], sprintf('%04d-%02d-%02d', $year, $parts['m'], $parts['d']), $text);
        }

        try {
            $parsed = Carbon::parse($date, ExcelDate::getDefaultTimezone());
        } catch (InvalidFormatException $e) {
            throw InvalidDateException::inColumn($this->title, $text, $e);
        }

        // Carbon fills in missing parts from today and accepts relative and
        // overflowing dates, so the result has to match what the text says.
        ['year' => $year, 'month' => $month, 'day' => $day] = date_parse($date);

        if ($parsed->format('Y-n-j') !== "{$year}-{$month}-{$day}") {
            throw InvalidDateException::inColumn($this->title, $text);
        }

        return $parsed;
    }

    /**
     * The order of day, month and year in the column's format, day first when the
     * format doesn't tell.
     */
    protected function dateOrder(): string
    {
        // Quoted literals and times can contain a d or m that isn't part of the date.
        $format = preg_replace('~"[^"]*"|h+:m+|AM/PM~i', '', (string) $this->format);

        return match (1) {
            preg_match('~y\W*m+\W*d~i', (string) $format) => 'ymd',
            preg_match('~m\W*d~i', (string) $format)      => 'mdy',
            default                                       => 'dmy',
        };
    }
}
