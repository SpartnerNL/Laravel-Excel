<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Tests\Concerns;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Iterator;
use Maatwebsite\Excel\Columns\Text;
use Maatwebsite\Excel\Concerns\HasReferencesToOtherSheets;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithColumns;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Events\BeforeImport;
use Maatwebsite\Excel\Exceptions\SheetNotFoundException;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Row;
use Maatwebsite\Excel\Tests\TestCase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes\DataProvider;
use ZipArchive;

final class WithMultipleSheetsByIndexTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $files = [];

    /**
     * @var list<string>
     */
    private array $loadedSheets = [];

    /**
     * @var list<int|string>
     */
    private array $unknownSheets = [];

    protected function tearDown(): void
    {
        array_map(File::delete(...), $this->files);

        parent::tearDown();
    }

    #[DataProvider('formats')]
    public function test_only_loads_the_sheets_selected_by_index(string $format): void
    {
        $file = $this->givenWorkbook(['A' => 'a', 'B' => 'b', 'C' => 'c', 'D' => 'd'], $format);

        $this->assertSame([3 => [['d']], 1 => [['b']]], $this->toArray([3, 1], $file));
        $this->assertSame(['B', 'D'], $this->loadedSheets);
    }

    /**
     * @return Iterator<string, array{string}>
     */
    public static function formats(): Iterator
    {
        yield 'xlsx' => ['Xlsx'];
        yield 'xls' => ['Xls'];
        yield 'ods' => ['Ods'];
    }

    public function test_imports_the_sheet_selected_by_index(): void
    {
        $sheet = new class implements ToArray
        {
            /**
             * @var array<int, array<array-key, mixed>>
             */
            public array $rows = [];

            public function array(array $array): void
            {
                $this->rows = $array;
            }
        };

        Excel::import($this->givenImport([2 => $sheet]), $this->givenWorkbook(['A' => 'a', 'B' => 'b', 'C' => 'c']));

        $this->assertSame([['c']], $sheet->rows);
        $this->assertSame(['C'], $this->loadedSheets);
    }

    public function test_keeps_the_keys_of_the_selected_sheets_in_a_collection(): void
    {
        $file = $this->givenWorkbook(['A' => 'a', 'B' => 'b', 'C' => 'c']);

        $sheets = Excel::toCollection($this->givenImport([2 => $this->givenSheetImport(), 'B' => $this->givenSheetImport()]), $file);

        $this->assertSame([2, 'B'], $sheets->keys()->all());
        $this->assertEquals([new Collection(['c'])], $sheets[2]->all());
        $this->assertEquals([new Collection(['b'])], $sheets['B']->all());
    }

    public function test_only_loads_the_sheets_selected_by_index_and_name(): void
    {
        $file = $this->givenWorkbook(['A' => 'a', 'B' => 'b', 'C' => 'c', 'D' => 'd']);

        $this->assertSame(['D' => [['d']], 1 => [['b']]], $this->toArray(['D', 1], $file));
        $this->assertSame(['B', 'D'], $this->loadedSheets);
    }

    public function test_can_select_the_same_sheet_by_index_and_name(): void
    {
        $file = $this->givenWorkbook(['A' => 'a', 'B' => 'b', 'C' => 'c']);

        $this->assertSame([1 => [['b']], 'B' => [['b']]], $this->toArray([1, 'B'], $file, HasReferencesToOtherSheets::class));
    }

    public function test_ignores_case_of_names_that_are_mixed_with_indexes(): void
    {
        $file = $this->givenWorkbook(['A' => 'a', 'B' => 'b', 'Clients' => 'c']);

        $this->assertSame(['CLIENTS' => [['c']], 0 => [['a']]], $this->toArray(['CLIENTS', 0], $file));
        $this->assertSame(['A', 'Clients'], $this->loadedSheets);
    }

    public function test_can_select_sheets_by_index_when_their_names_differ_only_in_case(): void
    {
        $file = $this->givenWorkbook(['Data' => 'a', 'data' => 'b', 'Other' => 'c']);

        $this->assertSame([1 => [['b']], 0 => [['a']]], $this->toArray([1, 0], $file));
        $this->assertSame(['Data', 'data'], $this->loadedSheets);
    }

    public function test_treats_a_numeric_sheet_name_as_an_index(): void
    {
        $file = $this->givenWorkbook(['2023' => 'a', '2024' => 'b', '1' => 'c']);

        $this->assertSame([1 => [['b']]], $this->toArray([1], $file));

        $this->expectException(SheetNotFoundException::class);
        $this->expectExceptionMessage('Your requested sheet index: 2024 is out of bounds. The actual number of sheets is 3.');

        $this->toArray([1, 2024], $file);
    }

    public function test_counts_hidden_sheets(): void
    {
        $file = $this->givenWorkbook(['A' => 'a', 'B' => 'b', 'C' => 'c'], configure: function (Spreadsheet $spreadsheet): void {
            $spreadsheet->getSheet(1)->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
        });

        $this->assertSame([1 => [['b']], 2 => [['c']]], $this->toArray([1, 2], $file));
        $this->assertSame(['B', 'C'], $this->loadedSheets);
    }

    public function test_does_not_count_chart_sheets(): void
    {
        $file = $this->givenWorkbook(['Chart' => 'a', 'B' => 'b', 'C' => 'c']);

        $zip = new ZipArchive;
        $zip->open($file);
        foreach (['[Content_Types].xml', 'xl/_rels/workbook.xml.rels'] as $part) {
            $zip->addFromString($part, preg_replace(
                ['~(sheet1\.xml"[^>]*\.)worksheet\+xml~', '~relationships/worksheet("[^>]*sheet1\.xml)~'],
                ['$1chartsheet+xml', 'relationships/chartsheet$1'],
                $zip->getFromName($part)
            ));
        }
        $zip->close();

        $this->assertSame([1 => [['c']]], $this->toArray([1], $file));
        $this->assertSame(['B', 'C'], $this->loadedSheets);
    }

    public function test_counts_an_ods_sheet_named_zero(): void
    {
        $file = $this->givenWorkbook(['0' => 'a', 'B' => 'b', 'C' => 'c'], 'Ods');

        $this->assertSame([1 => [['b']]], $this->toArray([1], $file));
    }

    public function test_unknown_index_next_to_a_known_index_throws_with_the_number_of_sheets_in_the_file(): void
    {
        $this->expectException(SheetNotFoundException::class);
        $this->expectExceptionMessage('Your requested sheet index: 3 is out of bounds. The actual number of sheets is 3.');

        $this->toArray([1, 3], $this->givenWorkbook(['A' => 'a', 'B' => 'b', 'C' => 'c']));
    }

    public function test_unknown_index_and_name_next_to_a_known_index_can_be_skipped(): void
    {
        $file = $this->givenWorkbook(['A' => 'a', 'B' => 'b', 'C' => 'c']);

        $this->assertSame([1 => [['b']]], $this->toArray([1, 3, 'Unknown'], $file, SkipsUnknownSheets::class));
        $this->assertSame([3, 'Unknown'], $this->unknownSheets);
        $this->assertSame(['B'], $this->loadedSheets);
    }

    public function test_reads_a_formula_that_refers_to_an_unselected_sheet(): void
    {
        $file = $this->givenWorkbook(['A' => 21, 'B' => '=A!A1*2']);

        $this->assertSame([1 => [['=A!A1*2']]], $this->toArray([1], $file));
        $this->assertSame(['B'], $this->loadedSheets);
    }

    /**
     * @param  Import&object{value: mixed}  $sheetImport
     */
    #[DataProvider('importsThatCanCalculateFormulas')]
    public function test_loads_all_sheets_when_the_import_can_calculate_formulas(Import $sheetImport): void
    {
        // The writer stores no calculated value, so the formula needs the other sheet.
        $file = $this->givenWorkbook(['A' => 21, 'B' => '=A!A1*2']);

        Excel::import($this->givenImport([1 => $sheetImport]), $file);

        $this->assertEquals(42, $sheetImport->value);
        $this->assertSame(['A', 'B'], $this->loadedSheets);
    }

    /**
     * @return Iterator<string, array{Import}>
     */
    public static function importsThatCanCalculateFormulas(): Iterator
    {
        yield 'WithCalculatedFormulas' => [new class implements ToArray, WithCalculatedFormulas
        {
            public mixed $value = null;

            public function array(array $array): void
            {
                $this->value = $array[0][0];
            }
        }];
        yield 'WithColumns' => [new class implements ToArray, WithColumns
        {
            public mixed $value = null;

            /**
             * @return Text[]
             */
            public function columns(): array
            {
                return [Text::make('Total')];
            }

            public function array(array $array): void
            {
                $this->value = $array[0]['total'];
            }
        }];
        yield 'OnEachRow' => [new class implements OnEachRow
        {
            public mixed $value = null;

            public function onRow(Row $row): void
            {
                $this->value = $row->toArray(null, true)[0];
            }
        }];
        yield 'WithEvents' => [new class implements Import, WithEvents
        {
            public mixed $value = null;

            public function registerEvents(): array
            {
                return [
                    AfterSheet::class => function (AfterSheet $event): void {
                        $this->value = $event->sheet->getDelegate()->getCell('A1')->getCalculatedValue();
                    },
                ];
            }
        }];
    }

    public function test_can_select_the_only_sheet_of_a_csv_by_index(): void
    {
        $file = $this->givenWorkbook(['A' => 'a'], 'Csv');

        $this->assertSame([0 => [['a']]], $this->toArray([0], $file));
        $this->assertSame([0 => [['a']]], $this->toArray([0, 1], $file, SkipsUnknownSheets::class));
        $this->assertSame([1], $this->unknownSheets);

        $this->expectException(SheetNotFoundException::class);
        $this->expectExceptionMessage('Your requested sheet index: 1 is out of bounds. The actual number of sheets is 1.');

        $this->toArray([1], $file);
    }

    /**
     * @param  list<int|string>  $keys
     * @param  class-string|null  $concern
     * @return array<array-key, array<int, array<array-key, mixed>>>
     */
    private function toArray(array $keys, string $file, ?string $concern = null): array
    {
        return Excel::toArray($this->givenImport(array_fill_keys($keys, $this->givenSheetImport($concern))), $file);
    }

    /**
     * @param  class-string|null  $concern
     */
    private function givenSheetImport(?string $concern = null): Import
    {
        return match ($concern) {
            HasReferencesToOtherSheets::class => new class implements HasReferencesToOtherSheets, Import
            {
            },
            SkipsUnknownSheets::class => new readonly class(fn (int|string $sheet): int|string => $this->unknownSheets[] = $sheet) implements Import, SkipsUnknownSheets
            {
                public function __construct(private Closure $onUnknownSheet)
                {
                }

                public function onUnknownSheet(int|string $sheetName): void
                {
                    ($this->onUnknownSheet)($sheetName);
                }
            },
            default => new class implements Import
            {
            },
        };
    }

    /**
     * @param  array<array-key, Import>  $sheets
     */
    private function givenImport(array $sheets): Import
    {
        $beforeImport = function (BeforeImport $event): void {
            $this->loadedSheets = $event->getReader()->getDelegate()->getSheetNames();
        };

        return new readonly class($sheets, $beforeImport) implements Import, WithEvents, WithMultipleSheets
        {
            /**
             * @param  array<array-key, Import>  $sheets
             */
            public function __construct(private array $sheets, private Closure $beforeImport)
            {
            }

            public function sheets(): array
            {
                return $this->sheets;
            }

            /**
             * @return Closure[]
             */
            public function registerEvents(): array
            {
                return [BeforeImport::class => $this->beforeImport];
            }
        };
    }

    /**
     * @param  array<array-key, mixed>  $sheets  Value of the first cell of each sheet by its name.
     * @param  (Closure(Spreadsheet): void)|null  $configure
     */
    private function givenWorkbook(array $sheets, string $format = 'Xlsx', ?Closure $configure = null): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->removeSheetByIndex(0);

        foreach ($sheets as $name => $value) {
            $worksheet = $spreadsheet->createSheet();
            $worksheet->setTitle((string) $name, false, false);
            $worksheet->setCellValue('A1', $value);
        }

        if ($configure instanceof Closure) {
            $configure($spreadsheet);
        }

        $this->files[] = $file = sys_get_temp_dir() . '/' . uniqid('sheets-') . '.' . strtolower($format);

        $writer = IOFactory::createWriter($spreadsheet, $format);
        $writer->setPreCalculateFormulas(false);
        $writer->save($file);

        return $file;
    }
}
