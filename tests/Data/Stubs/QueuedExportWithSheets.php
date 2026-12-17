<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Tests\Data\Stubs;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class QueuedExportWithSheets implements Export, WithMultipleSheets
{
    use Exportable;

    /**
     * @param  array<array-key, SheetWith100Rows>  $sheets
     */
    public function __construct(
        private readonly array $sheets,
    ) {
    }

    /**
     * @return array<array-key, SheetWith100Rows>
     */
    public function sheets(): array
    {
        return $this->sheets;
    }
}
