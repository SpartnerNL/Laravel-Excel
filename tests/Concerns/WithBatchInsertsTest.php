<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Tests\Concerns;

use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Tests\Data\Stubs\Database\Group;
use Maatwebsite\Excel\Tests\Data\Stubs\Database\User;
use Maatwebsite\Excel\Tests\TestCase;

final class WithBatchInsertsTest extends TestCase
{
    /**
     * Setup the test environment.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->loadLaravelMigrations(['--database' => 'testing']);
        $this->loadMigrationsFrom(__DIR__ . '/../Data/Stubs/Database/Migrations');
    }

    public function test_can_import_to_model_in_batches(): void
    {
        DB::connection()->enableQueryLog();

        $import = new class implements ToModel, WithBatchInserts
        {
            use Importable;

            public function model(array $row): User
            {
                return new User([
                    'name'     => $row[0],
                    'email'    => $row[1],
                    'password' => 'secret',
                ]);
            }

            public function batchSize(): int
            {
                return 2;
            }
        };

        $import->import('import-users.xlsx');

        $this->assertCount(1, DB::getQueryLog());
        DB::connection()->disableQueryLog();

        $this->assertDatabaseHas('users', [
            'name'  => 'Patrick Brouwers',
            'email' => 'patrick@maatwebsite.nl',
        ]);

        $this->assertDatabaseHas('users', [
            'name'  => 'Taylor Otwell',
            'email' => 'taylor@laravel.com',
        ]);
    }

    public function test_can_import_to_model_in_batches_bigger_file(): void
    {
        DB::connection()->enableQueryLog();

        $import = new class implements ToModel, WithBatchInserts
        {
            use Importable;

            public function model(array $row): Group
            {
                return new Group([
                    'name' => $row[0],
                ]);
            }

            public function batchSize(): int
            {
                return 1000;
            }
        };

        $import->import('import-batches.xlsx');

        $this->assertCount(5000 / $import->batchSize(), DB::getQueryLog());
        DB::connection()->disableQueryLog();
    }

    public function test_can_import_multiple_different_types_of_models_in_single_to_model(): void
    {
        DB::connection()->enableQueryLog();

        $import = new class implements ToModel, WithBatchInserts
        {
            use Importable;

            /**
             * @return array{0: User, 1: Group}
             */
            public function model(array $row): array
            {
                $user = new User([
                    'name'     => $row[0],
                    'email'    => $row[1],
                    'password' => 'secret',
                ]);

                $group = new Group([
                    'name' => $row[0],
                ]);

                return [$user, $group];
            }

            public function batchSize(): int
            {
                return 2;
            }
        };

        $import->import('import-users.xlsx');

        // Expected 2 batch queries, 1 for users, 1 for groups
        $this->assertCount(2, DB::getQueryLog());

        $this->assertSame(2, User::count());
        $this->assertSame(2, Group::count());

        DB::connection()->disableQueryLog();
    }

    public function test_can_import_models_with_different_attributes_in_one_batch(): void
    {
        $import = new class implements ToModel, WithBatchInserts
        {
            use Importable;

            public function model(array $row): User
            {
                // The models have the same number of attributes, but not the same ones.
                return new User([
                    'name'     => $row[0],
                    'email'    => $row[1],
                    'password' => 'secret',
                    ...$row[0] === 'Patrick Brouwers'
                        ? ['remember_token' => 'token']
                        : ['email_verified_at' => '2026-01-01 00:00:00'],
                ]);
            }

            public function batchSize(): int
            {
                return 2;
            }
        };

        $import->import('import-users.xlsx');

        $this->assertSame(2, User::count());

        $this->assertDatabaseHas('users', [
            'name'              => 'Patrick Brouwers',
            'email'             => 'patrick@maatwebsite.nl',
            'password'          => 'secret',
            'remember_token'    => 'token',
            'email_verified_at' => null,
        ]);

        $this->assertDatabaseHas('users', [
            'name'              => 'Taylor Otwell',
            'email'             => 'taylor@laravel.com',
            'password'          => 'secret',
            'remember_token'    => null,
            'email_verified_at' => '2026-01-01 00:00:00',
        ]);
    }

    public function test_skipped_empty_rows_do_not_count_towards_the_batch_size(): void
    {
        DB::connection()->enableQueryLog();

        $import = new class implements SkipsEmptyRows, ToModel, WithBatchInserts
        {
            use Importable;

            public function model(array $row): Group
            {
                return new Group([
                    'name' => $row[0],
                ]);
            }

            public function batchSize(): int
            {
                return 2;
            }
        };

        // Rows 1, 3 and 5 have data, the rows in between are empty.
        $import->import('import-empty-rows.xlsx');

        // One binding (name) per inserted row.
        $this->assertSame([2, 1], array_map(
            fn (array $query): int => count($query['bindings']),
            DB::getQueryLog()
        ));
        DB::connection()->disableQueryLog();

        $this->assertSame(['Test1', 'Test3', 'Test5'], Group::query()->orderBy('id')->pluck('name')->all());
    }

    public function test_rows_skipped_by_is_empty_when_do_not_count_towards_the_batch_size(): void
    {
        DB::connection()->enableQueryLog();

        $import = new class implements SkipsEmptyRows, ToModel, WithBatchInserts
        {
            use Importable;

            public function model(array $row): Group
            {
                return new Group([
                    'name' => $row[0],
                ]);
            }

            public function batchSize(): int
            {
                return 2;
            }

            /**
             * @param  array<array-key, mixed>  $row
             */
            public function isEmptyWhen(array $row): bool
            {
                return $row[0] === 'Empty';
            }
        };

        // Row 4 of 10 is skipped.
        $import->import('skip-empty-rows-with-is-empty-when.xlsx');

        $this->assertSame([2, 2, 2, 2, 1], array_map(
            fn (array $query): int => count($query['bindings']),
            DB::getQueryLog()
        ));
        DB::connection()->disableQueryLog();

        $this->assertSame(9, Group::count());
    }

    public function test_has_timestamps_when_imported_in_batches(): void
    {
        $import = new class implements ToModel, WithBatchInserts
        {
            use Importable;

            public function model(array $row): User
            {
                return new User([
                    'name'     => $row[0],
                    'email'    => $row[1],
                    'password' => 'secret',
                ]);
            }

            public function batchSize(): int
            {
                return 2;
            }
        };

        $import->import('import-users.xlsx');

        $user = User::first();

        $this->assertNotNull($user->created_at);
        $this->assertNotNull($user->updated_at);
    }
}
