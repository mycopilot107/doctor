<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    protected $fillable = [
        'group',
        'key',
        'value',
        'type',
        'is_public',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
        ];
    }

    /**
     * Key/value pairs stored for a settings group.
     *
     * @return array<string, string|null>
     */
    public static function valuesForGroup(string $group): array
    {
        return static::query()->where('group', $group)->pluck('value', 'key')->all();
    }

    /**
     * Create or update a single setting inside a group.
     */
    public static function put(string $group, string $key, ?string $value, string $type = 'string'): self
    {
        return static::updateOrCreate(
            ['key' => $key],
            ['group' => $group, 'value' => $value, 'type' => $type],
        );
    }
}
