<?php

namespace Maatwebsite\Excel\Validators;

use Illuminate\Contracts\Validation\Factory;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException as IlluminateValidationException;
use Maatwebsite\Excel\Concerns\SkipsOnFailure;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Exceptions\RowSkippedException;

class RowValidator
{
    /**
     * Rules that have only column names as parameters.
     */
    private const array RULES_WITH_COLUMNS = [
        'confirmed',
        'different',
        'exclude_with',
        'exclude_without',
        'missing_with',
        'missing_with_all',
        'present_with',
        'present_with_all',
        'prohibits',
        'required_with',
        'required_with_all',
        'required_without',
        'required_without_all',
        'same',
    ];

    /**
     * Rules that have a column name as the first parameter.
     */
    private const array RULES_WITH_COLUMN_FIRST = [
        'accepted_if',
        'declined_if',
        'exclude_if',
        'exclude_unless',
        'missing_if',
        'missing_unless',
        'present_if',
        'present_unless',
        'prohibited_if',
        'prohibited_if_accepted',
        'prohibited_if_declined',
        'prohibited_unless',
        'required_if',
        'required_if_accepted',
        'required_if_declined',
        'required_unless',
    ];

    /**
     * Rules that have either a number or a column name as the parameter.
     */
    private const array RULES_WITH_NUMBER_OR_COLUMN = [
        'gt',
        'gte',
        'lt',
        'lte',
    ];

    /**
     * Rules that have either a date or a column name as the parameter.
     */
    private const array RULES_WITH_DATE_OR_COLUMN = [
        'after',
        'after_or_equal',
        'before',
        'before_or_equal',
    ];

    public function __construct(
        private readonly Factory $validator,
    ) {
    }

    /**
     * @param  array<int, array<array-key, mixed>>  $rows
     *
     * @throws ValidationException
     * @throws RowSkippedException
     */
    public function validate(array $rows, WithValidation $import): void
    {
        $rules      = $this->rules($import, $rows);
        $messages   = $this->messages($import);
        $attributes = $this->attributes($import);

        try {
            $validator = $this->validator->make($rows, $rules, $messages, $attributes);

            if (method_exists($import, 'withValidator')) {
                $import->withValidator($validator);
            }

            $validator->validate();
        } catch (IlluminateValidationException $e) {
            $failures = [];
            foreach ($e->errors() as $attribute => $messages) {
                $row           = (int) strtok($attribute, '.');
                $attributeName = strtok('');
                $attributeName = $attributes['*.' . $attributeName] ?? $attributeName;

                $failures[] = new Failure(
                    $row,
                    $attributeName,
                    str_replace($attribute, $attributeName, $messages),
                    $rows[$row] ?? []
                );
            }

            if ($import instanceof SkipsOnFailure) {
                $import->onFailure(...$failures);
                throw new RowSkippedException(...$failures);
            }

            throw new ValidationException(
                $e,
                $failures
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function messages(WithValidation $import): array
    {
        return method_exists($import, 'customValidationMessages')
            ? $this->formatKey($import->customValidationMessages())
            : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(WithValidation $import): array
    {
        return method_exists($import, 'customValidationAttributes')
            ? $this->formatKey($import->customValidationAttributes())
            : [];
    }

    /**
     * @param  array<int, array<array-key, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function rules(WithValidation $import, array $rows): array
    {
        return array_map(
            fn (string|object|callable|array $rule): string|object|callable|array => $this->formatRule($rule, $rows),
            $this->formatKey($import->rules())
        );
    }

    /**
     * @param  array<array-key, mixed>  $elements
     * @return array<string, mixed>
     */
    private function formatKey(array $elements): array
    {
        return collect($elements)->mapWithKeys(function (mixed $element, $attribute): array {
            $attribute = Str::startsWith($attribute, '*.') ? $attribute : '*.' . $attribute;

            return [$attribute => $element];
        })->all();
    }

    /**
     * @param  string|object|callable|array<array-key, mixed>  $rules
     * @param  array<int, array<array-key, mixed>>  $rows
     * @return string|object|callable|array<array-key, mixed>
     */
    private function formatRule(string|object|callable|array $rules, array $rows): string|object|callable|array
    {
        if (is_array($rules)) {
            foreach ($rules as $rule) {
                $formatted[] = is_string($rule)
                    ? $this->prefixColumns($rule, $rows)
                    : $this->formatRule($rule, $rows);
            }

            return $formatted ?? [];
        }

        if (is_object($rules) || is_callable($rules)) {
            return $rules;
        }

        return implode('|', array_map(fn (string $rule): string => $this->prefixColumns($rule, $rows), explode('|', $rules)));
    }

    /**
     * Point the column names in the parameters of a rule to the row that is being validated.
     *
     * @param  array<int, array<array-key, mixed>>  $rows
     */
    private function prefixColumns(string $rule, array $rows): string
    {
        // A rule without parameters, e.g. the name in ['required_if', 'type', 'a']
        if (!str_contains($rule, ':')) {
            return $rule;
        }

        [$name, $parameters] = explode(':', $rule, 2) + [1 => ''];
        // Laravel trims the rule name, e.g. in 'nullable | required_with:name'
        $name = trim($name);

        $prefix = fn (string $column): string => Str::startsWith($column, '*.') ? $column : '*.' . $column;

        if (in_array($name, self::RULES_WITH_COLUMNS, true)) {
            return $name . ':' . implode(',', array_map($prefix, explode(',', $parameters)));
        }

        if (in_array($name, self::RULES_WITH_COLUMN_FIRST, true)) {
            return $name . ':' . $prefix($parameters);
        }

        if (in_array($name, self::RULES_WITH_NUMBER_OR_COLUMN, true) && !is_numeric($parameters)) {
            return $name . ':' . $prefix($parameters);
        }

        if (in_array($name, self::RULES_WITH_DATE_OR_COLUMN, true) && $this->isDateColumn($parameters, $rows)) {
            return $name . ':' . $prefix($parameters);
        }

        return $rule;
    }

    /**
     * Laravel reads a parameter as a date before it looks for a column with that name. A date in a custom
     * `date_format` can't be recognised here, so only names that exist in the rows count as columns.
     *
     * @param  array<int, array<array-key, mixed>>  $rows
     */
    private function isDateColumn(string $parameter, array $rows): bool
    {
        return !is_numeric($parameter)
            && strtotime($parameter) === false
            && collect($rows)->contains(fn (array $row): bool => Arr::has($row, $parameter));
    }
}
