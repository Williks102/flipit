<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Cast d'une colonne PostgreSQL TEXT[] vers un tableau PHP.
 */
class PgTextArray implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null || $value === '{}' || $value === '') {
            return [];
        }

        $inner = substr($value, 1, -1);
        $items = str_getcsv($inner, ',', '"', '\\');

        return array_values(array_map(fn ($v) => (string) $v, $items));
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        return self::toLiteral((array) $value);
    }

    /** @param  array<int, string>  $values */
    public static function toLiteral(array $values): string
    {
        $escaped = array_map(
            fn ($v) => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $v).'"',
            array_values($values)
        );

        return '{'.implode(',', $escaped).'}';
    }
}
