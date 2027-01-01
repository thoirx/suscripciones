<?php

namespace App\Support;

/** Protege los textos libres de los CSV que pueden abrirse en hojas de cálculo. */
final class Csv
{
    public static function spreadsheetText(string $value): string
    {
        return preg_match('/\A(?:[\p{Z}\s\p{Cf}]*[=+@-]|[\p{Z}\p{Cf}]*[\t\r\n])/u', $value) ? "'".$value : $value;
    }
}
