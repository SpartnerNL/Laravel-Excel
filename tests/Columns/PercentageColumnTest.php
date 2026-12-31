<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Tests\Columns;

use Iterator;
use Maatwebsite\Excel\Columns\Percentage;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithColumns;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\StringHelper;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;

final class PercentageColumnTest extends BaseColumnTestCase
{
    #[DataProvider('importValues')]
    public function test_can_read_fractions(mixed $given, string $givenDataType, float $expected): void
    {
        $this->givenCellValue($given, $givenDataType);

        $this->assertSame($expected, $this->readCellValue(Percentage::make('Rate')));
    }

    /**
     * @return Iterator<string, array{mixed, string, float}>
     */
    public static function importValues(): Iterator
    {
        yield 'Number' => [0.29, DataType::TYPE_NUMERIC, 0.29];
        yield 'Percentage as text' => ['29%', DataType::TYPE_STRING, 0.29];
        yield 'Negative percentage as text' => ['-12.5 %', DataType::TYPE_STRING, -0.125];
        yield 'Percentage with thousands as text' => ['1,250%', DataType::TYPE_STRING, 12.5];
        yield 'Number as text' => ['0.29', DataType::TYPE_STRING, 0.29];
        yield 'Empty' => [null, DataType::TYPE_NULL, 0.0];
    }

    #[DataProvider('wholeNumberImportValues')]
    public function test_can_read_whole_numbers(mixed $given, string $givenDataType, float $expected): void
    {
        $this->givenCellValue($given, $givenDataType);

        $this->assertSame($expected, $this->readCellValue(Percentage::make('Rate')->fromWholeNumbers()));
    }

    /**
     * @return Iterator<string, array{mixed, string, float}>
     */
    public static function wholeNumberImportValues(): Iterator
    {
        yield 'Number' => [0.29, DataType::TYPE_NUMERIC, 29.0];
        yield 'Number with decimals' => [0.07125, DataType::TYPE_NUMERIC, 7.125];
        yield 'Percentage as text' => ['29%', DataType::TYPE_STRING, 29.0];
        yield 'Empty' => [null, DataType::TYPE_NULL, 0.0];
    }

    #[DataProvider('decimalCommaImportValues')]
    public function test_can_read_percentages_with_a_decimal_comma(string $given, float $fraction, float $wholeNumber): void
    {
        $decimalSeparator   = StringHelper::getDecimalSeparator();
        $thousandsSeparator = StringHelper::getThousandsSeparator();

        try {
            StringHelper::setDecimalSeparator(',');
            StringHelper::setThousandsSeparator('.');

            $this->givenCellValue($given, DataType::TYPE_STRING);

            $this->assertSame($fraction, $this->readCellValue(Percentage::make('Rate')));
            $this->assertSame($wholeNumber, $this->readCellValue(Percentage::make('Rate')->fromWholeNumbers()));
        } finally {
            StringHelper::setDecimalSeparator($decimalSeparator);
            StringHelper::setThousandsSeparator($thousandsSeparator);
        }
    }

    /**
     * @return Iterator<string, array{string, float, float}>
     */
    public static function decimalCommaImportValues(): Iterator
    {
        yield 'Decimals' => ['12,5%', 0.125, 12.5];
        yield 'Negative' => ['-7,25 %', -0.0725, -7.25];
        yield 'Thousands' => ['1.250,5%', 12.505, 1250.5];
    }

    public function test_can_read_a_formatted_fraction(): void
    {
        $this->givenCellValue(0.125, DataType::TYPE_NUMERIC, NumberFormat::FORMAT_PERCENTAGE_00);

        $column = Percentage::make('Rate')->format(NumberFormat::FORMAT_PERCENTAGE_00)->formatted();

        $this->assertEqualsWithDelta(0.125, $this->readCellValue($column), PHP_FLOAT_EPSILON);
    }

    #[DataProvider('fileTypes')]
    public function test_can_import_exported_percentages(string $filePath): void
    {
        $export = new class implements FromArray, WithColumns
        {
            use Exportable;

            /**
             * @return list<array<string, int>>
             */
            public function array(): array
            {
                return [['rate' => 10], ['rate' => 29], ['rate' => -5]];
            }

            /**
             * @return list<Percentage>
             */
            public function columns(): array
            {
                return [Percentage::make('Rate')->fromWholeNumbers()];
            }
        };

        $import = new class implements ToArray, WithColumns, WithHeadingRow
        {
            use Importable;

            public bool $called = false;

            /**
             * @param  array<int, array<string, float>>  $array
             */
            public function array(array $array): void
            {
                $this->called = true;

                Assert::assertSame([['rate' => 10.0], ['rate' => 29.0], ['rate' => -5.0]], $array);
            }

            /**
             * @return list<Percentage>
             */
            public function columns(): array
            {
                return [Percentage::make('Rate')->fromWholeNumbers()];
            }
        };

        $export->store($filePath);
        $import->import($filePath);

        $this->assertTrue($import->called);
    }

    /**
     * @return Iterator<string, array{string}>
     */
    public static function fileTypes(): Iterator
    {
        yield 'csv' => ['percentages.csv'];
        yield 'xlsx' => ['percentages.xlsx'];
    }
}
