<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Tests\Concerns;

use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Row;
use Maatwebsite\Excel\Tests\TestCase;
use PHPUnit\Framework\Assert;

final class WithColumnLimitTest extends TestCase
{
    /**
     * Setup the test environment.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->loadLaravelMigrations(['--database' => 'testing']);
    }

    public function test_can_import_to_array_with_column_limit(): void
    {
        $import = new class implements ToArray, WithColumnLimit
        {
            use Importable;

            public function array(array $array): void
            {
                Assert::assertSame([
                    [
                        'Patrick Brouwers',
                    ],
                    [
                        'Taylor Otwell',
                    ],
                ], $array);
            }

            public function endColumn(): string
            {
                return 'A';
            }
        };

        $import->import('import-users.xlsx');
    }

    public function test_can_import_to_array_with_column_limit_and_skips_empty_rows(): void
    {
        $import = new class implements SkipsEmptyRows, ToArray, WithColumnLimit
        {
            use Importable;

            public function array(array $array): void
            {
                Assert::assertSame([
                    [
                        'Test1',
                        'Test2',
                        null,
                        null,
                    ],
                    [
                        'Test3',
                        'Test4',
                        null,
                        null,
                    ],
                    [
                        'Test5',
                        'Test6',
                        null,
                        null,
                    ],
                ], $array);
            }

            public function endColumn(): string
            {
                return 'D';
            }
        };

        $import->import('import-empty-rows.xlsx');
    }

    public function test_skips_rows_that_are_empty_up_to_the_column_limit_when_importing_to_model(): void
    {
        $import = new class implements SkipsEmptyRows, ToModel, WithColumnLimit
        {
            use Importable;

            /**
             * @var list<array<array-key, mixed>>
             */
            public array $rows = [];

            public function model(array $row): null
            {
                $this->rows[] = $row;

                return null;
            }

            public function endColumn(): string
            {
                return 'B';
            }
        };

        $import->import('import-rows-outside-column-limit.csv');

        $this->assertSame([
            ['Test1', 'Test2'],
            ['Test3', null],
            [null, 'Test4'],
        ], $import->rows);
    }

    public function test_skips_rows_that_are_empty_up_to_the_column_limit_when_importing_on_each_row(): void
    {
        $import = new class implements OnEachRow, SkipsEmptyRows, WithColumnLimit
        {
            use Importable;

            /**
             * @var list<array<array-key, mixed>>
             */
            public array $rows = [];

            public function onRow(Row $row): void
            {
                $this->rows[] = $row->toArray(null, false, false, $this->endColumn());
            }

            public function endColumn(): string
            {
                return 'B';
            }
        };

        $import->import('import-rows-outside-column-limit.csv');

        $this->assertSame([
            ['Test1', 'Test2'],
            ['Test3', null],
            [null, 'Test4'],
        ], $import->rows);
    }
}
