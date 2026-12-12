<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Tests\Concerns;

use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Tests\TestCase;

final class FromArrayTest extends TestCase
{
    public function test_can_export_from_array(): void
    {
        $export = new class implements FromArray
        {
            use Exportable;

            public function array(): array
            {
                return [
                    ['test', 'test'],
                    ['test', 'test'],
                ];
            }
        };

        $response = $export->store('from-array-store.xlsx');

        $this->assertTrue($response);

        $contents = $this->readAsArray(__DIR__ . '/../Data/Disks/Local/from-array-store.xlsx', 'Xlsx');

        $this->assertSame($export->array(), $contents);
    }

    public function test_keeps_all_rows_when_the_first_cell_is_blank(): void
    {
        $export = new class implements FromArray
        {
            use Exportable;

            public function array(): array
            {
                // Rows are written in chunks of 1000.
                return [[null, 'row 1'], ...array_map(fn (int $row): array => ["{$row}", "row {$row}"], range(2, 2001))];
            }
        };

        $export->store('from-array-with-blank-first-cell.xlsx');

        $contents = $this->readAsArray(__DIR__ . '/../Data/Disks/Local/from-array-with-blank-first-cell.xlsx', 'Xlsx');

        $this->assertSame($export->array(), $contents);
    }
}
