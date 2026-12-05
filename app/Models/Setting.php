<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Setting extends Model
{
    use LogsActivity;

    protected string $activityModule = 'Pengaturan Perusahaan';

    protected $fillable = ['key', 'value', 'group', 'type', 'description'];

    public static function get(string $key, mixed $default = null): mixed
    {
        try {
            if (! Schema::hasTable('settings')) {
                return $default;
            }

            return Cache::rememberForever("app_setting_{$key}", function () use ($key, $default) {
                $setting = static::where('key', $key)->first();

                return $setting !== null && $setting->value !== null && $setting->value !== ''
                    ? $setting->value
                    : $default;
            });
        } catch (\Throwable) {
            return $default;
        }
    }

    public static function set(string $key, ?string $value, string $group = 'company', ?string $description = null): void
    {
        static::updateOrCreate(
            ['key' => $key],
            array_filter([
                'value' => $value,
                'group' => $group,
                'description' => $description,
            ], static fn ($v, $k) => $k === 'value' || $v !== null, ARRAY_FILTER_USE_BOTH)
        );

        Cache::forget("app_setting_{$key}");
    }
}
