<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Columns;

use Closure;
use PhpOffice\PhpSpreadsheet\Calculation\Exception as CalculationException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

trait Readable
{
    /**
     * @throws CalculationException
     */
    public function read(Cell $cell): mixed
    {
        $value = $this->value($cell);

        if ($this->nullable && blank($value)) {
            return null;
        }

        $value = $this->cast($value);

        if ($this->attribute instanceof Closure) {
            return ($this->attribute)($value, $cell);
        }

        return $value;
    }

    /**
     * @throws CalculationException
     */
    protected function value(Cell $cell): mixed
    {
        if ($this->formatted === true) {
            // Without a format of its own the column reads the cell as displayed,
            // which is what WithFormatData asks for.
            return $this->format === null
                ? $cell->getFormattedValue()
                : $this->formatValue($cell, $this->format);
        }

        return $cell->getCalculatedValue();
    }

    protected function cast(mixed $value): mixed
    {
        return $value;
    }

    /**
     * Mirrors Cell::getFormattedValue(), which can only use the format of the cell itself.
     * Changing the cell style for every cell is slow and alters the sheet being read.
     *
     * @throws CalculationException
     */
    private function formatValue(Cell $cell, string $format): string
    {
        $calendar = Date::getExcelCalendar();
        Date::setExcelCalendar($cell->getWorksheet()->getParent()?->getExcelCalendar());

        try {
            return NumberFormat::toFormattedString(
                $cell->getCalculatedValueString(),
                (string) (new NumberFormat)->setFormatCode($format)->getFormatCode(true)
            );
        } finally {
            Date::setExcelCalendar($calendar);
        }
    }
}
