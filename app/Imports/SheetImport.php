<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToArray;

/** Reads the first sheet of an Excel or CSV file as plain rows. */
class SheetImport implements ToArray
{
    public function array(array $array): void
    {
        //
    }
}
