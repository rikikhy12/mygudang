<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;

class DocumentNumberHelper
{
    /**
     * Generate the next unique sequential document number for a given prefix and date.
     * Safe against gaps caused by deleted records.
     */
    public static function next(
        string $table,
        string $column,
        string $prefix,
        ?string $date = null,
        int $padLength = 4
    ): string {
        $timestamp = $date ? strtotime($date) : time();
        $datePrefix = date('Ymd', $timestamp !== false ? $timestamp : time());
        $fullPrefix = $prefix.'-'.$datePrefix.'-';

        $latest = DB::table($table)
            ->where($column, 'like', $fullPrefix.'%')
            ->orderByDesc($column)
            ->value($column);

        $seq = 1;
        if (is_string($latest) && str_starts_with($latest, $fullPrefix)) {
            $suffix = substr($latest, strlen($fullPrefix));
            if (ctype_digit($suffix)) {
                $seq = (int) $suffix + 1;
            }
        }

        $candidate = $fullPrefix.str_pad((string) $seq, $padLength, '0', STR_PAD_LEFT);
        while (DB::table($table)->where($column, $candidate)->exists()) {
            $seq++;
            $candidate = $fullPrefix.str_pad((string) $seq, $padLength, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }
}
