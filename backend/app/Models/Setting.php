<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    public static function valueFor(string $key, ?string $default = null): ?string
    {
        $value = static::query()->where('key', $key)->value('value');

        return $value === null ? $default : $value;
    }

    /** @return array<string, ?string> */
    public static function valuesFor(array $keys): array
    {
        $values = static::query()->whereIn('key', $keys)->pluck('value', 'key')->all();

        return array_merge(array_fill_keys($keys, null), $values);
    }
}
