<?php

namespace App\Support\Inventory;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Rentang tanggal filter daftar (?date_from=&date_to=, format Y-m-d); nilai yang tidak valid diabaikan, bukan error. */
class ListDates
{
    public static function from(Request $request): ?CarbonInterface
    {
        return self::parse($request->input('date_from'));
    }

    public static function to(Request $request): ?CarbonInterface
    {
        return self::parse($request->input('date_to'));
    }

    private static function parse(mixed $value): ?CarbonInterface
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return rescue(fn () => Carbon::createFromFormat('Y-m-d', trim($value))?->startOfDay(), null, false);
    }
}
