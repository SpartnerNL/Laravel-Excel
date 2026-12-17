<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Tests\Data\Stubs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Tests\Data\Stubs\Database\User;

/**
 * @implements WithMapping<User>
 */
class FromUsersQueryExportWithBlankFirstCell implements FromQuery, ShouldQueue, WithCustomChunkSize, WithMapping
{
    use Exportable;

    /**
     * @return Builder<User>
     */
    public function query(): Builder
    {
        return User::query()->orderBy('id');
    }

    /**
     * @param  User  $row
     */
    public function map(mixed $row): array
    {
        return [
            null,
            $row->email,
        ];
    }

    public function chunkSize(): int
    {
        return 30;
    }
}
