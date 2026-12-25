<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Remembers which columns a table has, so requests need not ask the database. Forgotten after a migration. */
class TableColumns
{
    private const TABLES = ['users', 'vehicles', 'shops', 'bookings', 'notifications', 'coupons', 'ratings'];

    public static function of(string $table): array
    {
        $columns = Cache::get(self::key($table));
        if (!$columns) {
            $columns = Schema::getColumnListing($table);
            if ($columns) {
                Cache::forever(self::key($table), $columns);
            }
        }

        return $columns;
    }

    public static function has(string $table, string $column): bool
    {
        return in_array($column, self::of($table), true);
    }

    public static function forget(): void
    {
        foreach (self::TABLES as $table) {
            Cache::forget(self::key($table));
        }
    }

    private static function key(string $table): string
    {
        return 'columns:' . md5(DB::getDatabaseName()) . ":{$table}";
    }
}
