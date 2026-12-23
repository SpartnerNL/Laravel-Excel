<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Tests\Concerns;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithGroupedHeadingRow;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Row;
use Maatwebsite\Excel\Tests\Data\Stubs\Database\User;
use Maatwebsite\Excel\Tests\TestCase;
use Maatwebsite\Excel\Validators\ValidationException;
use PHPUnit\Framework\Assert;

final class WithValidationTest extends TestCase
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

    public function test_can_validate_rows(): void
    {
        $import = new class implements ToModel, WithValidation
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

            /**
             * @return In[]
             */
            public function rules(): array
            {
                return [
                    '1' => Rule::in(['patrick@maatwebsite.nl']),
                ];
            }
        };

        try {
            $import->import('import-users.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 2, '1', [
                'The selected 1(field)? is invalid.',
            ]);

            $this->assertRegex(
                '/There was an error on row 2. The selected 1 (field)?is invalid./',
                $e->errors()[0][0]
            );
        }
    }

    public function test_can_validate_rows_with_closure_validation_rules(): void
    {
        $import = new class implements ToModel, WithValidation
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

            /**
             * @return Closure[]
             */
            public function rules(): array
            {
                return [
                    '1' => function ($attribute, $value, $onFail): void {
                        if ($value !== 'patrick@maatwebsite.nl') {
                            $onFail('Value in column 1 is not an allowed e-mail.');
                        }
                    },
                ];
            }
        };

        try {
            $import->import('import-users.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 2, '1', [
                'Value in column 1 is not an allowed e-mail.',
            ]);

            $this->assertRegex(
                '/There was an error on row 2. Value in column 1 is not an allowed e-mail./',
                $e->errors()[0][0]
            );
        }
    }

    public function test_can_validate_rows_with_custom_validation_rule_objects(): void
    {
        $import = new class implements ToModel, WithValidation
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

            public function rules(): array
            {
                return [
                    '1' => new class implements ValidationRule
                    {
                        public function validate(string $attribute, mixed $value, Closure $fail): void
                        {
                            if ($value !== 'patrick@maatwebsite.nl') {
                                $fail('Value is not an allowed e-mail.');
                            }
                        }
                    },
                ];
            }
        };

        try {
            $import->import('import-users.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 2, '1', [
                'Value is not an allowed e-mail.',
            ]);

            $this->assertRegex(
                '/There was an error on row 2. Value is not an allowed e-mail./',
                $e->errors()[0][0]
            );
        }
    }

    public function test_can_validate_rows_with_conditionality(): void
    {
        $import = new class implements ToModel, WithValidation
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

            public function rules(): array
            {
                return [
                    'conditional_required_column' => 'required_if:1,patrick@maatwebsite.nl',
                ];
            }
        };

        try {
            $import->import('import-users.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 1, 'conditional_required_column', [
                'The conditional_required_column field is required when 1.1 is patrick@maatwebsite.nl.',
            ]);
        }
    }

    public function test_can_validate_rows_with_unless_conditionality(): void
    {
        $import = new class implements ToModel, WithValidation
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

            public function rules(): array
            {
                return [
                    'conditional_required_unless_column' => 'required_unless:1,patrick@maatwebsite.nl',
                ];
            }
        };

        try {
            $import->import('import-users.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 2, 'conditional_required_unless_column', [
                'The conditional_required_unless_column field is required unless 2.1 is in patrick@maatwebsite.nl.',
            ]);
        }
    }

    public function test_can_validate_rows_with_combined_rules_with_colons(): void
    {
        $import = new class implements ToModel, WithValidation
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

            public function rules(): array
            {
                return [
                    '1' => 'required_with:0|unique:users,email',
                ];
            }
        };

        $import->import('import-users.xlsx');

        $this->assertDatabaseHas('users', [
            'email' => 'patrick@maatwebsite.nl',
        ]);

        try {
            $import->import('import-users.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 1, '1', [
                'The 1 has already been taken.',
            ]);
        }
    }

    public function test_can_validate_with_custom_attributes(): void
    {
        $import = new class implements ToModel, WithValidation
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

            /**
             * @return In[]
             */
            public function rules(): array
            {
                return [
                    '1' => Rule::in(['patrick@maatwebsite.nl']),
                ];
            }

            /**
             * @return array<int, string>
             */
            public function customValidationAttributes(): array
            {
                return ['1' => 'email'];
            }
        };

        try {
            $import->import('import-users.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 2, 'email', [
                'The selected email is invalid.',
            ]);
        }
    }

    public function test_can_validate_with_custom_attributes_pointing_to_another_attribute(): void
    {
        $import = new class implements ToModel, WithValidation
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

            public function rules(): array
            {
                return [
                    '1' => ['required'],
                    '2' => ['required_with:*.1'],
                ];
            }

            /**
             * @return array<int, string>
             */
            public function customValidationAttributes(): array
            {
                return ['1' => 'email', '2' => 'password'];
            }
        };

        try {
            $import->import('import-users.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 1, 'password', [
                'The password field is required when email is present.',
            ]);
        }
    }

    public function test_can_validate_with_custom_message(): void
    {
        $import = new class implements ToModel, WithValidation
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

            /**
             * @return In[]
             */
            public function rules(): array
            {
                return [
                    '1' => Rule::in(['patrick@maatwebsite.nl']),
                ];
            }

            /**
             * @return array<string, string>
             */
            public function customValidationMessages(): array
            {
                return [
                    '1.in' => 'Custom message for :attribute.',
                ];
            }
        };

        try {
            $import->import('import-users.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 2, '1', [
                'Custom message for 1.',
            ]);
        }
    }

    public function test_can_validate_rows_with_headings(): void
    {
        $import = new class implements ToModel, WithHeadingRow, WithValidation
        {
            use Importable;

            public function model(array $row): User
            {
                return new User([
                    'name'     => $row['name'],
                    'email'    => $row['email'],
                    'password' => 'secret',
                ]);
            }

            /**
             * @return In[]
             */
            public function rules(): array
            {
                return [
                    'email' => Rule::in(['patrick@maatwebsite.nl']),
                ];
            }
        };

        try {
            $import->import('import-users-with-headings.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 3, 'email', [
                'The selected email is invalid.',
            ]);
        }
    }

    public function test_can_validate_rows_with_rules_referring_to_other_columns(): void
    {
        $import = new class implements ToModel, WithHeadingRow, WithValidation
        {
            use Importable;

            public function model(array $row): User
            {
                return new User([
                    'name'     => $row['name'],
                    'email'    => $row['email'],
                    'password' => 'secret',
                ]);
            }

            /**
             * @param  array<string, mixed>  $row
             * @return array<string, mixed>
             */
            public function prepareForValidation(array $row): array
            {
                return $row + ['confirm' => $row['email']];
            }

            /**
             * @return array<string, string>
             */
            public function rules(): array
            {
                return [
                    'confirm' => 'same:email',
                    'email'   => 'prohibited_if:name,Taylor Otwell',
                ];
            }
        };

        try {
            $import->import('import-users-with-headings.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->assertCount(1, $e->failures());
            $this->validateFailure($e, 3, 'email', [
                'The email field is prohibited when 3.name is Taylor Otwell.',
            ]);
        }
    }

    public function test_can_validate_rows_with_grouped_headings(): void
    {
        $import = new class implements ToModel, WithGroupedHeadingRow, WithValidation
        {
            use Importable;

            /**
             * Prepare the data for validation.
             *
             * @param  array<array-key, mixed>  $row
             * @return array<array-key, mixed>
             */
            public function prepareForValidation(array $row, int $index): array
            {
                if ($index === 2) {
                    Assert::assertIsArray($row['options']);
                    $row['options'] = 'not an array';
                }

                return $row;
            }

            public function model(array $row): User
            {
                return new User([
                    'name'     => $row['name'],
                    'email'    => $row['email'],
                    'password' => 'secret',
                    'options'  => $row['options'],
                ]);
            }

            public function rules(): array
            {
                return [
                    'options' => 'array',
                ];
            }
        };

        try {
            $import->import('import-users-with-grouped-headers.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 2, 'options', [
                'The options( field)? must be an array.',
            ]);
        }
    }

    public function test_can_validate_rows_in_batches(): void
    {
        $import = new class implements ToModel, WithBatchInserts, WithHeadingRow, WithValidation
        {
            use Importable;

            public function model(array $row): User
            {
                return new User([
                    'name'     => $row['name'],
                    'email'    => $row['email'],
                    'password' => 'secret',
                ]);
            }

            public function batchSize(): int
            {
                return 2;
            }

            /**
             * @return In[]
             */
            public function rules(): array
            {
                return [
                    'email' => Rule::in(['patrick@maatwebsite.nl']),
                ];
            }
        };

        try {
            $import->import('import-users-with-headings.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 3, 'email', [
                'The selected email is invalid.',
            ]);
        }
    }

    public function test_can_validate_using_oneachrow(): void
    {
        $import = new class implements OnEachRow, WithHeadingRow, WithValidation
        {
            use Importable;

            public function onRow(Row $row): void
            {
                $values = $row->toArray();

                new User([
                    'name'     => $values['name'],
                    'email'    => $values['email'],
                    'password' => 'secret',
                ]);
            }

            /**
             * @return In[]
             */
            public function rules(): array
            {
                return [
                    'email' => Rule::in(['patrick@maatwebsite.nl']),
                ];
            }
        };

        try {
            $import->import('import-users-with-headings.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 3, 'email', [
                'The selected email is invalid.',
            ]);
        }
    }

    public function test_can_validate_using_collection(): void
    {
        $import = new class implements ToCollection, WithHeadingRow, WithValidation
        {
            use Importable;

            public function collection(Collection $collection): void
            {
                //
            }

            /**
             * @return In[]
             */
            public function rules(): array
            {
                return [
                    'email' => Rule::in(['patrick@maatwebsite.nl']),
                ];
            }
        };

        try {
            $import->import('import-users-with-headings.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 3, 'email', [
                'The selected email is invalid.',
            ]);
        }
    }

    public function test_can_validate_using_array(): void
    {
        $import = new class implements ToArray, WithHeadingRow, WithValidation
        {
            use Importable;

            public function array(array $array): void
            {
                //
            }

            /**
             * @return In[]
             */
            public function rules(): array
            {
                return [
                    'email' => Rule::in(['patrick@maatwebsite.nl']),
                ];
            }
        };

        try {
            $import->import('import-users-with-headings.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 3, 'email', [
                'The selected email is invalid.',
            ]);
        }
    }

    public function test_reports_worksheet_row_number_using_collection_with_skipped_empty_rows(): void
    {
        $import = new class implements SkipsEmptyRows, ToCollection, WithValidation
        {
            use Importable;

            public function collection(Collection $collection): void
            {
                //
            }

            /**
             * @return In[]
             */
            public function rules(): array
            {
                return [
                    '0' => Rule::in(['Test1', 'Test3']),
                ];
            }
        };

        try {
            $import->import('import-empty-rows.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 5, '0', [
                'The selected 0 is invalid.',
            ]);
        }
    }

    public function test_reports_worksheet_row_number_using_array_with_skipped_empty_rows(): void
    {
        $import = new class implements SkipsEmptyRows, ToArray, WithValidation
        {
            use Importable;

            public function array(array $array): void
            {
                //
            }

            /**
             * @return In[]
             */
            public function rules(): array
            {
                return [
                    '0' => Rule::in(['Test1', 'Test3']),
                ];
            }
        };

        try {
            $import->import('import-empty-rows.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 5, '0', [
                'The selected 0 is invalid.',
            ]);
        }
    }

    public function test_reports_worksheet_row_number_with_skipped_empty_rows_when_importing_in_chunks(): void
    {
        $import = new class implements SkipsEmptyRows, ToCollection, WithChunkReading, WithValidation
        {
            use Importable;

            public function collection(Collection $collection): void
            {
                //
            }

            public function chunkSize(): int
            {
                return 3;
            }

            /**
             * @return In[]
             */
            public function rules(): array
            {
                return [
                    '0' => Rule::in(['Test1', 'Test3']),
                ];
            }
        };

        try {
            $import->import('import-empty-rows.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 5, '0', [
                'The selected 0 is invalid.',
            ]);
        }
    }

    public function test_can_configure_validator(): void
    {
        $import = new class implements ToModel, WithValidation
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

            public function rules(): array
            {
                return [
                    '1' => 'email',
                ];
            }

            public function withValidator(Validator $validator): void
            {
                $validator->sometimes('*.1', [Rule::in(['patrick@maatwebsite.nl'])], fn (): true => true);
            }
        };

        try {
            $import->import('import-users.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 2, '1', [
                'The selected 1 is invalid.',
            ]);

            $this->assertRegex(
                '/There was an error on row 2. The selected 1 (field)?is invalid./',
                $e->errors()[0][0]
            );
        }
    }

    public function test_can_prepare_using_toarray(): void
    {
        $import = new class implements ToArray, WithValidation
        {
            use Importable;

            public function rules(): array
            {
                return [
                    '1' => 'email',
                ];
            }

            /**
             * Prepare the data for validation.
             *
             * @param  array<array-key, mixed>  $row
             * @return array<array-key, mixed>
             */
            public function prepareForValidation(array $row, int $index): array
            {
                if ($index === 2) {
                    $row[1] = 'not an email';
                }

                return $row;
            }

            public function array(array $array): void
            {
            }
        };

        try {
            $import->import('import-users.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 2, '1', [
                'The 1( field)? must be a valid email address.',
            ]);

            $this->assertRegex(
                '/There was an error on row 2. The 1( field)? must be a valid email address./',
                $e->errors()[0][0]
            );
        }
    }

    public function test_can_prepare_using_tocollection(): void
    {
        $import = new class implements ToCollection, WithValidation
        {
            use Importable;

            public function rules(): array
            {
                return [
                    '1' => 'email',
                ];
            }

            /**
             * Prepare the data for validation.
             *
             * @param  array<array-key, mixed>  $row
             * @return array<array-key, mixed>
             */
            public function prepareForValidation(array $row, int $index): array
            {
                if ($index === 2) {
                    $row[1] = 'not an email';
                }

                return $row;
            }

            public function collection(Collection $collection): void
            {
            }
        };

        try {
            $import->import('import-users.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 2, '1', [
                'The 1( field)? must be a valid email address.',
            ]);

            $this->assertRegex(
                '/There was an error on row 2. The 1( field)? must be a valid email address./',
                $e->errors()[0][0]
            );
        }
    }

    public function test_can_prepare_using_tomodel(): void
    {
        $import = new class implements ToModel, WithValidation
        {
            use Importable;

            public function rules(): array
            {
                return [
                    '1' => 'email',
                ];
            }

            /**
             * Prepare the data for validation.
             *
             * @param  array<array-key, mixed>  $row
             * @return array<array-key, mixed>
             */
            public function prepareForValidation(array $row, int $index): array
            {
                if ($index === 2) {
                    $row[1] = 'not an email';
                }

                return $row;
            }

            public function model(array $row): User
            {
                return new User([
                    'name'     => $row[0],
                    'email'    => $row[1],
                    'password' => 'secret',
                ]);
            }
        };

        try {
            $import->import('import-users.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 2, '1', [
                'The 1( field)? must be a valid email address.',
            ]);

            $this->assertRegex(
                '/There was an error on row 2. The 1( field)? must be a valid email address./',
                $e->errors()[0][0]
            );
        }
    }

    public function test_can_prepare_using_oneachrow(): void
    {
        $import = new class implements OnEachRow, WithValidation
        {
            use Importable;

            public function rules(): array
            {
                return [
                    '1' => 'email',
                ];
            }

            /**
             * Prepare the data for validation.
             *
             * @param  array<array-key, mixed>  $row
             * @return array<array-key, mixed>
             */
            public function prepareForValidation(array $row, int $index): array
            {
                if ($index === 2) {
                    $row[1] = 'not an email';
                }

                return $row;
            }

            public function onRow(Row $row): void
            {
                User::query()->create([
                    'name'     => $row[0],
                    'email'    => $row[1],
                    'password' => 'secret',
                ]);
            }
        };

        try {
            $import->import('import-users.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 2, '1', [
                'The 1( field)? must be a valid email address.',
            ]);

            $this->assertRegex(
                '/There was an error on row 2. The 1( field)? must be a valid email address./',
                $e->errors()[0][0]
            );
        }
    }

    public function test_can_prepare_using_skipsemptyrows(): void
    {
        $import = new class implements OnEachRow, SkipsEmptyRows, WithValidation
        {
            use Importable;

            public function rules(): array
            {
                return [
                    '1' => 'email',
                ];
            }

            /**
             * Prepare the data for validation.
             *
             * @param  array<array-key, mixed>  $row
             * @return array<array-key, mixed>
             */
            public function prepareForValidation(array $row, int $index): array
            {
                if ($index === 2) {
                    $row[1] = 'not an email';
                }

                return $row;
            }

            public function onRow(Row $row): void
            {
                User::query()->create([
                    'name'     => $row[0],
                    'email'    => $row[1],
                    'password' => 'secret',
                ]);
            }
        };

        try {
            $import->import('import-users.xlsx');
            self::fail();
        } catch (ValidationException $e) {
            $this->validateFailure($e, 2, '1', [
                'The 1( field)? must be a valid email address.',
            ]);

            $this->assertRegex(
                '/There was an error on row 2. The 1( field)? must be a valid email address./',
                $e->errors()[0][0]
            );
        }
    }

    /**
     * @param  list<string>  $messages
     */
    private function validateFailure(ValidationException $e, int $row, string $attribute, array $messages): void
    {
        $failures = $e->failures();
        $failure  = head($failures);

        $this->assertSame($row, $failure->row());
        $this->assertSame($attribute, $failure->attribute());
        $this->assertSame($row, $failure->jsonSerialize()['row']);
        $this->assertSame($attribute, $failure->jsonSerialize()['attribute']);

        $this->assertRegex('/' . $messages[0] . '/', $failure->errors()[0]);
        $this->assertRegex('/' . $messages[0] . '/', $failure->jsonSerialize()['errors'][0]);
    }
}
