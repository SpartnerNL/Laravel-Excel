<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Tests\Jobs;

use Maatwebsite\Excel\Excel;
use Maatwebsite\Excel\Jobs\AppendDataToSheet;
use Maatwebsite\Excel\Tests\Data\Stubs\QueuedExportWithBlankFirstCell;
use Maatwebsite\Excel\Tests\TestCase;
use Maatwebsite\Excel\Writer;

final class AppendDataToSheetTest extends TestCase
{
    public function test_handles_a_job_queued_before_after_other_rows_was_added(): void
    {
        $export        = new QueuedExportWithBlankFirstCell;
        $temporaryFile = $this->app->make(Writer::class)->export($export, Excel::XLSX);

        // Remove the property from the payload, like a job serialized by an older version.
        $payload = serialize(new AppendDataToSheet($export, $temporaryFile, Excel::XLSX, 0, [['A6', 'B6']]));
        $payload = str_replace('s:14:"afterOtherRows";b:0;', '', $payload, $removed);
        $payload = preg_replace_callback(
            '/^(O:\d+:"[^"]+":)(\d+)/',
            static fn (array $match): string => $match[1] . ((int) $match[2] - 1),
            $payload
        );

        $this->assertSame(1, $removed);
        $this->assertIsString($payload);

        $job = unserialize($payload);

        $this->assertInstanceOf(AppendDataToSheet::class, $job);

        $job->handle($this->app->make(Writer::class));

        $expected   = $export->collection()->all();
        $expected[] = ['A6', 'B6'];

        $this->assertSame($expected, $this->readAsArray($temporaryFile->getLocalPath(), Excel::XLSX));

        $temporaryFile->delete();
    }
}
