<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Tests\Validators;

use Illuminate\Contracts\Validation\Factory;
use Illuminate\Validation\Rule;
use Iterator;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Tests\TestCase;
use Maatwebsite\Excel\Validators\RowValidator;
use Maatwebsite\Excel\Validators\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use stdClass;

final class RowValidatorTest extends TestCase
{
    protected readonly RowValidator $validator;

    /**
     * Set up the test.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->validator = new RowValidator(app(Factory::class));
    }

    public function test_format_rule_with_array_input(): void
    {
        $rules = ['rule1', 'rule2'];

        $result = $this->callPrivateMethod('formatRule', [$rules, []]);

        $this->assertSame($rules, $result);
    }

    public function test_format_rule_with_object_input(): void
    {
        $rule = new stdClass;

        $result = $this->callPrivateMethod('formatRule', [$rule, []]);

        $this->assertSame($rule, $result);
    }

    public function test_format_rule_with_callable_input(): void
    {
        $rule = (fn (): string => 'callable');

        $result = $this->callPrivateMethod('formatRule', [$rule, []]);

        $this->assertSame($rule, $result);
    }

    public function test_format_rule_with_required_without_all(): void
    {
        $rule = 'required_without_all:first_name,last_name';

        $result = $this->callPrivateMethod('formatRule', [$rule, []]);

        $this->assertSame('required_without_all:*.first_name,*.last_name', $result);
    }

    public function test_format_rule_with_required_without(): void
    {
        $rule = 'required_without:first_name';

        $result = $this->callPrivateMethod('formatRule', [$rule, []]);

        $this->assertSame('required_without:*.first_name', $result);
    }

    public function test_format_rule_with_string_input_not_matching_pattern(): void
    {
        $rule = 'rule';

        $result = $this->callPrivateMethod('formatRule', [$rule, []]);

        $this->assertSame($rule, $result);
    }

    /**
     * @param  string|array<int, mixed>  $rule
     * @param  string|array<int, mixed>  $expected
     */
    #[DataProvider('columnRules')]
    public function test_format_rule_prefixes_columns(string|array $rule, string|array $expected): void
    {
        $this->assertSame($expected, $this->callPrivateMethod('formatRule', [$rule, []]));
    }

    /**
     * @return Iterator<string, array{array<int, mixed>|string, array<int, mixed>|string}>
     */
    public static function columnRules(): Iterator
    {
        yield 'required_with' => ['required_with:name', 'required_with:*.name'];
        yield 'required_with, multiple columns' => ['required_with:name,email', 'required_with:*.name,*.email'];
        yield 'required_with_all' => ['required_with_all:name,email', 'required_with_all:*.name,*.email'];
        yield 'required_if' => ['required_if:type,a,b', 'required_if:*.type,a,b'];
        yield 'required_if_accepted' => ['required_if_accepted:terms', 'required_if_accepted:*.terms'];
        yield 'required_unless' => ['required_unless:type,a', 'required_unless:*.type,a'];
        yield 'already prefixed' => ['required_with:*.name,email', 'required_with:*.name,*.email'];
        yield 'after a rule with a parameter' => ['max:3|required_without:name', 'max:3|required_without:*.name'];
        yield 'required_if after such a rule' => ['in:a,b|required_if:type,a', 'in:a,b|required_if:*.type,a'];
        yield 'before a rule with parameters' => ['required_if:type,a|in:a,b', 'required_if:*.type,a|in:a,b'];
        yield 'two rules' => ['required_with:a|required_without:b', 'required_with:*.a|required_without:*.b'];
        yield 'array of rules' => [['max:3', 'required_with:name'], ['max:3', 'required_with:*.name']];
        yield 'array with a pipe in a rule' => [['regex:/a|required_with:b/'], ['regex:/a|required_with:b/']];
        yield 'required_array_keys has no columns' => ['required_array_keys:a,b', 'required_array_keys:a,b'];
        yield 'spaces around the pipe' => ['nullable | required_without:name', 'nullable |required_without:*.name'];
        yield 'required_if with spaces around the pipe' => ['nullable | required_if:type,a', 'nullable |required_if:*.type,a'];
        yield 'rule in array form' => [['nullable', ['required_if', 'type', 'a']], ['nullable', ['required_if', 'type', 'a']]];
    }

    /**
     * The first row satisfies the rules of the `value` column, the second one doesn't.
     *
     * @param  string|object|array<int, mixed>  $rules
     * @param  array<string, mixed>  $valid
     * @param  array<string, mixed>  $invalid
     */
    #[DataProvider('rulesReferringToColumns')]
    #[DataProvider('rulesWithLiterals')]
    #[DataProvider('ruleObjects')]
    public function test_validates_rules_against_the_columns_of_the_same_row(string|object|array $rules, array $valid, array $invalid): void
    {
        $import = new readonly class($rules) implements WithValidation
        {
            /**
             * @param  string|object|array<int, mixed>  $rules
             */
            public function __construct(private string|object|array $rules)
            {
            }

            /**
             * @return array<string, mixed>
             */
            public function rules(): array
            {
                return ['value' => $this->rules];
            }
        };

        try {
            $this->validator->validate([2 => $valid, 3 => $invalid], $import);
            self::fail('The second row should not pass.');
        } catch (ValidationException $e) {
            $this->assertCount(1, $e->failures());
            $this->assertSame(3, $e->failures()[0]->row());
            $this->assertSame('value', $e->failures()[0]->attribute());
        }
    }

    /**
     * @return Iterator<string, array{string|array<int, string>, array<string, mixed>, array<string, mixed>}>
     */
    public static function rulesReferringToColumns(): Iterator
    {
        yield 'same' => ['same:other', ['value' => 'a', 'other' => 'a'], ['value' => 'a', 'other' => 'b']];
        yield 'same, already prefixed' => ['same:*.other', ['value' => 'a', 'other' => 'a'], ['value' => 'a', 'other' => 'b']];
        yield 'same, after another rule' => ['max:3|same:other', ['value' => 'a', 'other' => 'a'], ['value' => 'a', 'other' => 'b']];
        yield 'same, in an array' => [['max:3', 'same:other'], ['value' => 'a', 'other' => 'a'], ['value' => 'a', 'other' => 'b']];
        yield 'different' => ['different:other,another', ['value' => 'a', 'other' => 'b', 'another' => 'c'], ['value' => 'a', 'other' => 'b', 'another' => 'a']];
        yield 'confirmed' => ['confirmed:other', ['value' => 'a', 'other' => 'a'], ['value' => 'a', 'other' => 'b']];
        yield 'confirmed without a column' => ['confirmed', ['value' => 'a', 'value_confirmation' => 'a'], ['value' => 'a', 'value_confirmation' => 'b']];
        yield 'accepted_if' => ['accepted_if:other,x', ['value' => 'no', 'other' => 'y'], ['value' => 'no', 'other' => 'x']];
        yield 'declined_if' => ['declined_if:other,x', ['value' => 'yes', 'other' => 'y'], ['value' => 'yes', 'other' => 'x']];
        yield 'prohibited_if' => ['prohibited_if:other,x,y', ['value' => 'a', 'other' => 'z'], ['value' => 'a', 'other' => 'y']];
        yield 'prohibited_if, already prefixed' => ['prohibited_if:*.other,x', ['value' => 'a', 'other' => 'z'], ['value' => 'a', 'other' => 'x']];
        yield 'prohibited_if_accepted' => ['prohibited_if_accepted:other', ['value' => 'a', 'other' => 'no'], ['value' => 'a', 'other' => 'yes']];
        yield 'prohibited_if_declined' => ['prohibited_if_declined:other', ['value' => 'a', 'other' => 'yes'], ['value' => 'a', 'other' => 'no']];
        yield 'prohibited_unless' => ['prohibited_unless:other,x', ['value' => 'a', 'other' => 'x'], ['value' => 'a', 'other' => 'y']];
        yield 'prohibits' => ['prohibits:other,another', ['value' => 'a', 'other' => null, 'another' => null], ['value' => 'a', 'other' => null, 'another' => 'b']];
        yield 'exclude_if' => ['exclude_if:other,x|required', ['value' => null, 'other' => 'x'], ['value' => null, 'other' => 'y']];
        yield 'exclude_unless' => ['exclude_unless:other,x|required', ['value' => null, 'other' => 'y'], ['value' => null, 'other' => 'x']];
        yield 'exclude_with' => ['exclude_with:other|required', ['value' => null, 'other' => 'a'], ['value' => null]];
        yield 'exclude_without' => ['exclude_without:other|required', ['value' => null], ['value' => null, 'other' => 'a']];
        yield 'missing_if' => ['missing_if:other,x', ['value' => 'a', 'other' => 'y'], ['value' => 'a', 'other' => 'x']];
        yield 'missing_unless' => ['missing_unless:other,x', ['value' => 'a', 'other' => 'x'], ['value' => 'a', 'other' => 'y']];
        yield 'missing_with' => ['missing_with:other,another', ['value' => 'a'], ['value' => 'a', 'another' => 'b']];
        yield 'missing_with_all' => ['missing_with_all:other,another', ['value' => 'a', 'other' => 'b'], ['value' => 'a', 'other' => 'b', 'another' => 'c']];
        yield 'present_if' => ['present_if:other,x', ['other' => 'y'], ['other' => 'x']];
        yield 'present_unless' => ['present_unless:other,x', ['other' => 'x'], ['other' => 'y']];
        yield 'present_with' => ['present_with:other,another', ['id' => 1], ['another' => 'a']];
        yield 'present_with_all' => ['present_with_all:other,another', ['other' => 'a'], ['other' => 'a', 'another' => 'b']];
        yield 'gt' => ['numeric|gt:other', ['value' => 3, 'other' => 2], ['value' => 3, 'other' => 3]];
        yield 'gte' => ['numeric|gte:other', ['value' => 3, 'other' => 3], ['value' => 3, 'other' => 4]];
        yield 'lt' => ['numeric|lt:other', ['value' => 3, 'other' => 4], ['value' => 3, 'other' => 3]];
        yield 'lte' => ['numeric|lte:other', ['value' => 3, 'other' => 3], ['value' => 3, 'other' => 2]];
        yield 'after' => ['date|after:start_date', ['value' => '2025-01-02', 'start_date' => '2025-01-01'], ['value' => '2025-01-02', 'start_date' => '2025-01-02']];
        yield 'after_or_equal' => ['date|after_or_equal:start_date', ['value' => '2025-01-02', 'start_date' => '2025-01-02'], ['value' => '2025-01-02', 'start_date' => '2025-01-03']];
        yield 'before' => ['date|before:end_date', ['value' => '2025-01-02', 'end_date' => '2025-01-03'], ['value' => '2025-01-02', 'end_date' => '2025-01-02']];
        yield 'before_or_equal' => ['date|before_or_equal:end_date', ['value' => '2025-01-02', 'end_date' => '2025-01-02'], ['value' => '2025-01-02', 'end_date' => '2025-01-01']];
        yield 'after with a date format' => ['date_format:d/m/Y|after:start_date', ['value' => '31/01/2025', 'start_date' => '30/01/2025'], ['value' => '30/01/2025', 'start_date' => '31/01/2025']];
    }

    /**
     * @return Iterator<string, array{string|array<int, string>, array<string, mixed>, array<string, mixed>}>
     */
    public static function rulesWithLiterals(): Iterator
    {
        yield 'gt a number' => ['numeric|gt:5', ['value' => 6], ['value' => 5]];
        yield 'gte with a decimal' => ['numeric|gte:5.5', ['value' => 5.5], ['value' => 5.4]];
        yield 'lt a number' => ['numeric|lt:5', ['value' => 4], ['value' => 5]];
        yield 'lte with a negative number' => ['numeric|lte:-5', ['value' => -5], ['value' => -4]];
        yield 'after today' => ['date|after:today', ['value' => '2999-01-01'], ['value' => '2000-01-01']];
        yield 'after today with a column of that name' => ['date|after:today', ['value' => '2999-01-01', 'today' => '3000-01-01'], ['value' => '2000-01-01', 'today' => '1999-01-01']];
        yield 'before a date' => ['date|before:2025-01-01', ['value' => '2024-12-31'], ['value' => '2025-01-01']];
        yield 'before_or_equal a date in a custom format' => ['date_format:d/m/Y|before_or_equal:31/12/2024', ['value' => '31/12/2024'], ['value' => '01/01/2025']];
        yield 'date_equals' => ['date|date_equals:2025-01-01', ['value' => '2025-01-01'], ['value' => '2025-01-02']];
    }

    /**
     * @return Iterator<string, array{object|array<int, mixed>, array<string, mixed>, array<string, mixed>}>
     */
    public static function ruleObjects(): Iterator
    {
        yield 'Rule::prohibitedIf' => [Rule::prohibitedIf(true), ['value' => null], ['value' => 'a']];
        yield 'Rule::requiredIf' => [Rule::requiredIf(true), ['value' => 'a'], ['value' => null]];
        yield 'Rule::date' => [Rule::date()->after('today'), ['value' => '2999-01-01'], ['value' => '2000-01-01']];
        yield 'mixed with a string' => [[Rule::requiredIf(true), 'same:other'], ['value' => 'a', 'other' => 'a'], ['value' => 'a', 'other' => 'b']];
    }

    public function test_leaves_messages_and_attributes_as_they_are(): void
    {
        $import = new class implements WithValidation
        {
            /**
             * @return array<string, string>
             */
            public function rules(): array
            {
                return ['value' => 'same:other'];
            }

            /**
             * @return array<string, string>
             */
            public function customValidationMessages(): array
            {
                return ['value.same' => 'same: :attribute differs'];
            }

            /**
             * @return array<string, string>
             */
            public function customValidationAttributes(): array
            {
                return ['value' => 'different:value'];
            }
        };

        try {
            $this->validator->validate([2 => ['value' => 'a', 'other' => 'b']], $import);
            self::fail('The row should not pass.');
        } catch (ValidationException $e) {
            $this->assertSame('different:value', $e->failures()[0]->attribute());
            $this->assertSame(['same: different:value differs'], $e->failures()[0]->errors());
        }
    }

    /**
     * Call a private function.
     *
     * @param  array<mixed>  $args
     */
    public function callPrivateMethod(string $name, array $args): mixed
    {
        return (new ReflectionMethod(RowValidator::class, $name))->invokeArgs($this->validator, $args);
    }
}
