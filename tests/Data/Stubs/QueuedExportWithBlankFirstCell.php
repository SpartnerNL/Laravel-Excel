<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Tests\Data\Stubs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class QueuedExportWithBlankFirstCell implements FromCollection, ShouldQueue, WithCustomChunkSize, WithHeadings
{
    use Exportable;

    /**
     * @param  list<string>  $headings
     */
    public function __construct(
        private readonly array $headings = [],
    ) {
    }

    /**
     * @return Collection<int, array{string|null, string}>
     */
    public function collection(): Collection
    {
        return new Collection([
            [null, 'B1'],
            ['A2', 'B2'],
            ['A3', 'B3'],
            ['A4', 'B4'],
            ['A5', 'B5'],
        ]);
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function chunkSize(): int
    {
        return 2;
    }
}
