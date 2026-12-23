<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Tests\Columns;

use Carbon\Carbon;
use Iterator;
use Maatwebsite\Excel\Columns\Date;
use Maatwebsite\Excel\Columns\DateTime;
use Maatwebsite\Excel\Exceptions\InvalidDateException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PHPUnit\Framework\Attributes\DataProvider;

final class DateColumnTest extends BaseColumnTestCase
{
    #[DataProvider('dates')]
    public function test_can_read_dates(Date $column, mixed $given, string $dataType, string $expected): void
    {
        $this->givenCellValue($given, $dataType);

        $result = $this->readCellValue($column);

        $this->assertInstanceOf(Carbon::class, $result);
        $this->assertSame($expected, $result->toDateTimeString());
    }

    /**
     * @return Iterator<string, array{Date, mixed, string, string}>
     */
    public static function dates(): Iterator
    {
        yield 'serial' => [Date::make('Date'), 45296, DataType::TYPE_NUMERIC, '2024-01-05 00:00:00'];
        yield 'serial as text' => [Date::make('Date'), '45296', DataType::TYPE_STRING, '2024-01-05 00:00:00'];
        yield 'serial with time' => [DateTime::make('Date'), 45296.5, DataType::TYPE_NUMERIC, '2024-01-05 12:00:00'];
        yield 'serial with time as text' => [DateTime::make('Date'), '45296.5', DataType::TYPE_STRING, '2024-01-05 12:00:00'];

        yield 'ISO' => [Date::make('Date'), '2024-01-05', DataType::TYPE_STRING, '2024-01-05 00:00:00'];
        yield 'ISO in a day first column with time' => [DateTime::make('Date'), '2024-01-05 14:30:15', DataType::TYPE_STRING, '2024-01-05 14:30:15'];
        yield 'ISO with offset' => [DateTime::make('Date'), '2024-01-05T14:30:15+02:00', DataType::TYPE_STRING, '2024-01-05 14:30:15'];
        yield 'time is dropped from a date' => [Date::make('Date'), '2024-01-05 14:30:15', DataType::TYPE_STRING, '2024-01-05 00:00:00'];
        yield 'year first with slashes' => [Date::make('Date'), '2024/01/05', DataType::TYPE_STRING, '2024-01-05 00:00:00'];

        yield 'day first with slashes' => [Date::make('Date'), '05/01/2024', DataType::TYPE_STRING, '2024-01-05 00:00:00'];
        yield 'day first with dashes' => [Date::make('Date'), '5-1-2024', DataType::TYPE_STRING, '2024-01-05 00:00:00'];
        yield 'day first with dots' => [Date::make('Date'), '05.01.2024', DataType::TYPE_STRING, '2024-01-05 00:00:00'];
        yield 'day first with time' => [DateTime::make('Date'), '5/1/24 14:30', DataType::TYPE_STRING, '2024-01-05 14:30:00'];
        yield 'two digit year of the previous century' => [Date::make('Date'), '05/01/93', DataType::TYPE_STRING, '1993-01-05 00:00:00'];

        yield 'month first format' => [Date::make('Date')->format('mm/dd/yyyy'), '05/01/2024', DataType::TYPE_STRING, '2024-05-01 00:00:00'];
        yield 'month first format with dashes' => [Date::make('Date')->format(NumberFormat::FORMAT_DATE_XLSX14), '05-01-2024', DataType::TYPE_STRING, '2024-05-01 00:00:00'];
        yield 'month first format with weekday' => [Date::make('Date')->format('[$-F800]dddd, mmmm dd, yyyy'), '05/01/2024', DataType::TYPE_STRING, '2024-05-01 00:00:00'];
        yield 'month first format with time' => [DateTime::make('Date')->format('m/d/yy h:mm'), '5/1/24 14:30', DataType::TYPE_STRING, '2024-05-01 14:30:00'];
        yield 'day first format with literals' => [Date::make('Date')->format('d "de" mmmm "de" yyyy'), '05/01/2024', DataType::TYPE_STRING, '2024-01-05 00:00:00'];
        yield 'day first format after a time' => [DateTime::make('Date')->format('h:mm AM/PM d/m/yyyy'), '05/01/2024 14:30', DataType::TYPE_STRING, '2024-01-05 14:30:00'];
        yield 'year first format with a two digit year' => [Date::make('Date')->format('yy-mm-dd'), '24-01-05', DataType::TYPE_STRING, '2024-01-05 00:00:00'];

        yield 'month name' => [Date::make('Date'), '5 January 2024', DataType::TYPE_STRING, '2024-01-05 00:00:00'];
        yield 'weekday and month name' => [Date::make('Date'), 'Friday, January 5, 2024', DataType::TYPE_STRING, '2024-01-05 00:00:00'];
        yield 'surrounding whitespace' => [Date::make('Date'), ' 05/01/2024 ', DataType::TYPE_STRING, '2024-01-05 00:00:00'];
        yield 'formatted' => [Date::make('Date')->formatted(), 45296, DataType::TYPE_NUMERIC, '2024-01-05 00:00:00'];
        yield 'formatted with time' => [DateTime::make('Date')->formatted(), 45296.5, DataType::TYPE_NUMERIC, '2024-01-05 12:00:00'];
    }

    #[DataProvider('blanks')]
    public function test_reads_blank_cells_as_null(Date $column, ?string $given, string $dataType): void
    {
        $this->givenCellValue($given, $dataType);

        $this->assertNull($this->readCellValue($column));
    }

    /**
     * @return Iterator<string, array{Date, string|null, string}>
     */
    public static function blanks(): Iterator
    {
        yield 'null' => [Date::make('Date'), null, DataType::TYPE_NULL];
        yield 'null in a nullable column' => [Date::make('Date')->nullable(), null, DataType::TYPE_NULL];
        yield 'null with time' => [DateTime::make('Date'), null, DataType::TYPE_NULL];
        yield 'empty text' => [Date::make('Date'), '', DataType::TYPE_STRING];
        yield 'empty text in a nullable column' => [Date::make('Date')->nullable(), '', DataType::TYPE_STRING];
        yield 'whitespace' => [Date::make('Date'), ' ', DataType::TYPE_STRING];
    }

    #[DataProvider('invalidDates')]
    public function test_cannot_read_text_that_is_not_a_date(Date $column, string $given): void
    {
        $this->givenCellValue($given, DataType::TYPE_STRING);

        $this->expectException(InvalidDateException::class);
        $this->expectExceptionMessage(sprintf('Could not read "%s" in column [Birthday] as a date.', $given));

        $this->readCellValue($column);
    }

    /**
     * @return Iterator<string, array{Date, string}>
     */
    public static function invalidDates(): Iterator
    {
        yield 'text' => [Date::make('Birthday'), 'unknown'];
        yield 'text with time' => [DateTime::make('Birthday'), 'unknown'];
        yield 'relative date' => [Date::make('Birthday'), 'tomorrow'];
        yield 'single letter' => [Date::make('Birthday'), 'a'];
        yield 'time without a date' => [DateTime::make('Birthday'), '09:30'];
        yield 'date without a year' => [Date::make('Birthday'), '5 January'];
        yield 'month first in a day first column' => [Date::make('Birthday'), '01/25/2024'];
        yield 'day first in a month first column' => [Date::make('Birthday')->format('mm/dd/yyyy'), '25/01/2024'];
        yield 'day first in a year first column' => [Date::make('Birthday')->format('yyyy-mm-dd'), '05/01/2024'];
        yield 'day that does not exist' => [Date::make('Birthday'), '30/02/2024'];
        yield 'ISO day that does not exist' => [Date::make('Birthday'), '2024-02-30'];
        yield 'named day that does not exist' => [Date::make('Birthday'), '30 February 2024'];
        yield 'three digit year' => [Date::make('Birthday'), '05/01/202'];
    }
}
