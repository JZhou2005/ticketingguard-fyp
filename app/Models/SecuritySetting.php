<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecuritySetting extends Model
{
    protected $fillable = ['key', 'label', 'value', 'unit', 'description', 'is_editable'];

    protected function casts(): array { return ['is_editable' => 'boolean']; }

    public static function number(string $key, int $default): int
    {
        $value = static::query()->where('key', $key)->value('value');
        return $value === null ? $default : (int) $value;
    }
}
