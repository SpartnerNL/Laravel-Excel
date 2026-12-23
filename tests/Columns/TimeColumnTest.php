<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Tests\Columns;

use Carbon\Carbon;
use Iterator;
use Maatwebsite\Excel\Columns\Time;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PHPUnit\Framework\Attributes\DataProvider;

final class TimeColumnTest extends BaseColumnTestCase
{
    #[DataProvider('exportValues')]
    public function test_can_write_time_values(mixed $given, float $expected): void
    {
        $this->write(Time::make('Shift Start'), [
            'shift_start' => $given,
        ]);

        $this->assertCellValue($expected);
        $this->assertCellDataType(DataType::TYPE_NUMERIC);
        $this->assertNumberFormat(NumberFormat::FORMAT_DATE_TIME4);
    }

    /**
     * @return Iterator<int<0, max>, array{mixed, float}>
     */
    public static function exportValues(): Iterator
    {
        yield [Carbon::createFromTime(9, 30, 0), ExcelDate::dateTimeToExcel(Carbon::createFromTime(9, 30, 0))];
        yield [Carbon::createFromTime(17, 0, 0), ExcelDate::dateTimeToExcel(Carbon::createFromTime(17, 0, 0))];
        yield [0.75, 0.75];
    }

    #[DataProvider('importValues')]
    public function test_can_read_time_values(float $given, int $expectedHour, int $expectedMinute, int $expectedSecond): void
    {
        $this->givenCellValue($given, DataType::TYPE_NUMERIC, NumberFormat::FORMAT_DATE_TIME4);

        $result = $this->readCellValue(Time::make('Shift Start'));

        $this->assertInstanceOf(Carbon::class, $result);
        $this->assertSame($expectedHour, $result->hour);
        $this->assertSame($expectedMinute, $result->minute);
        $this->assertSame($expectedSecond, $result->second);
    }

    /**
     * @return Iterator<int<0, max>, array{float, int, int, int}>
     */
    public static function importValues(): Iterator
    {
        yield [ExcelDate::dateTimeToExcel(Carbon::createFromTime(9, 30, 0)), 9, 30, 0];
        yield [ExcelDate::dateTimeToExcel(Carbon::createFromTime(17, 0, 0)), 17, 0, 0];
        yield [ExcelDate::dateTimeToExcel(Carbon::createFromTime(0, 0, 0)), 0, 0, 0];
    }

    #[DataProvider('textValues')]
    public function test_can_read_time_values_from_text(string $given, string $expected): void
    {
        $this->givenCellValue($given, DataType::TYPE_STRING);

        $result = $this->readCellValue(Time::make('Shift Start'));

        $this->assertInstanceOf(Carbon::class, $result);
        $this->assertSame($expected, $result->toDateTimeString());
    }

    /**
     * @return Iterator<int<0, max>, array{string, string}>
     */
    public static function textValues(): Iterator
    {
        yield ['0.75', '1970-01-01 18:00:00'];
        yield ['09:30', '1970-01-01 09:30:00'];
        yield ['5:00:15 PM', '1970-01-01 17:00:15'];
        yield ['2024-01-05 09:30', '2024-01-05 09:30:00'];
    }

    public function test_reads_blank_time_values_as_null(): void
    {
        $this->givenCellValue(null, DataType::TYPE_NULL);

        $this->assertNull($this->readCellValue(Time::make('Shift Start')));
    }
}
