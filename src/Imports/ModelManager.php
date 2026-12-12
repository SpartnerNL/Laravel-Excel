<?php

namespace Maatwebsite\Excel\Imports;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\PersistRelations;
use Maatwebsite\Excel\Concerns\SkipsOnError;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithSkipDuplicates;
use Maatwebsite\Excel\Concerns\WithUpsertColumns;
use Maatwebsite\Excel\Concerns\WithUpserts;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Exceptions\RowSkippedException;
use Maatwebsite\Excel\Imports\Persistence\CascadePersistManager;
use Maatwebsite\Excel\Validators\RowValidator;
use Maatwebsite\Excel\Validators\ValidationException;
use Throwable;

class ModelManager
{
    /**
     * @var array<int, array<array-key, mixed>>
     */
    private array $rows = [];

    private bool $remembersRowNumber = false;

    public function __construct(
        private readonly RowValidator $validator,
        private readonly CascadePersistManager $cascade,
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $attributes
     */
    public function add(int $row, array $attributes): void
    {
        $this->rows[$row] = $attributes;
    }

    public function setRemembersRowNumber(bool $remembersRowNumber): void
    {
        $this->remembersRowNumber = $remembersRowNumber;
    }

    /**
     * @throws ValidationException
     */
    public function flush(ToModel $import, bool $massInsert = false): void
    {
        if ($import instanceof WithValidation) {
            $this->validateRows($import);
        }

        if ($massInsert) {
            $this->massFlush($import);
        } else {
            $this->singleFlush($import);
        }

        $this->rows = [];
    }

    /**
     * @param  array<array-key, mixed>  $attributes
     * @return Collection<int, Model>
     */
    public function toModels(ToModel $import, array $attributes, ?int $rowNumber = null): Collection
    {
        if ($this->remembersRowNumber && method_exists($import, 'rememberRowNumber')) {
            $import->rememberRowNumber($rowNumber);
        }

        return Collection::wrap($import->model($attributes));
    }

    private function massFlush(ToModel $import): void
    {
        $this->rows()
            ->flatMap(fn (array $attributes, ?int $index): Collection => $this->toModels($import, $attributes, $index))
            // Eloquent sets the timestamps of an upsert itself. If they were set here, created_at
            // would be one of the columns to update and existing models would lose their own.
            ->map(fn (Model $model): Model => $import instanceof WithUpserts ? $model : $this->prepare($model))
            // A query writes the same columns for every row, so models with other attributes need their own query.
            ->groupBy(fn (Model $model): string => $model::class . ':' . $this->attributeNames($model))
            ->each(function (Collection $models) use ($import): void {
                /** @var Model $model */
                $model = $models->first();
                $rows  = $models->map(fn (Model $model): array => $model->getAttributes())->all();

                try {
                    if ($import instanceof WithUpserts) {
                        $model::query()->upsert(
                            $rows,
                            $import->uniqueBy(),
                            $import instanceof WithUpsertColumns ? $import->upsertColumns() : null
                        );

                        return;
                    }

                    if ($import instanceof WithSkipDuplicates) {
                        $model::query()->insertOrIgnore($rows);

                        return;
                    }

                    $model::query()->insert($rows);
                } catch (Throwable $e) {
                    $this->handleException($import, $e);
                }
            });
    }

    private function attributeNames(Model $model): string
    {
        $names = array_keys($model->getAttributes());
        sort($names);

        return implode(',', $names);
    }

    private function singleFlush(ToModel $import): void
    {
        $this
            ->rows()
            ->each(function (array $attributes, ?int $index) use ($import): void {
                $this->toModels($import, $attributes, $index)->each(function (Model $model) use ($import): void {
                    try {
                        if ($import instanceof WithUpserts) {
                            $model->upsert(
                                $model->getAttributes(),
                                $import->uniqueBy(),
                                $import instanceof WithUpsertColumns ? $import->upsertColumns() : null
                            );

                            return;
                        }
                        if ($import instanceof WithSkipDuplicates) {
                            $model::query()->insertOrIgnore([$this->prepare($model)->getAttributes()]);

                            return;
                        }

                        if ($import instanceof PersistRelations) {
                            $this->cascade->persist($model);
                        } else {
                            $model->saveOrFail();
                        }
                    } catch (Throwable $e) {
                        $this->handleException($import, $e);
                    }
                });
            });
    }

    private function prepare(Model $model): Model
    {
        if ($model->usesTimestamps()) {
            $time = $model->freshTimestamp();

            $updatedAtColumn = $model->getUpdatedAtColumn();

            // If model has updated at column and not manually provided.
            if ($updatedAtColumn && $model->{$updatedAtColumn} === null) {
                $model->setUpdatedAt($time);
            }

            $createdAtColumn = $model->getCreatedAtColumn();

            // If model has created at column and not manually provided.
            if ($createdAtColumn && $model->{$createdAtColumn} === null) {
                $model->setCreatedAt($time);
            }
        }

        return $model;
    }

    /**
     * @throws ValidationException
     */
    private function validateRows(WithValidation $import): void
    {
        try {
            $this->validator->validate($this->rows, $import);
        } catch (RowSkippedException $e) {
            foreach ($e->skippedRows() as $row) {
                unset($this->rows[$row]);
            }
        }
    }

    /**
     * @return Collection<int, array<array-key, mixed>>
     */
    private function rows(): Collection
    {
        return new Collection($this->rows);
    }

    private function handleException(ToModel $import, Throwable $e): void
    {
        if (!$import instanceof SkipsOnError) {
            throw $e;
        }

        $import->onError($e);
    }
}
