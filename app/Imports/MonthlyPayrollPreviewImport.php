<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;

/** Reads raw rows; MonthlyPayrollImportService locates and validates the headings. */
class MonthlyPayrollPreviewImport implements ToArray, WithCalculatedFormulas
{
    public function array(array $array): void {}
}
