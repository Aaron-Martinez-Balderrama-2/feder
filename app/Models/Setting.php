<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    use MapeaApi;

    protected $table = 'ajustes';
    protected $primaryKey = 'clave';
    public $incrementing = false;
    protected $keyType = 'string';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = ['clave', 'valor'];

    protected array $mapaApi = [
        'setting_key' => 'clave',
        'setting_value' => 'valor',
    ];

    public static function getVal(string $key, ?string $default = null): ?string
    {
        return Cache::remember("setting_{$key}", 3600, function () use ($key, $default) {
            $setting = static::find($key);
            return $setting ? $setting->valor : $default;
        });
    }

    public static function setVal(string $key, ?string $value): void
    {
        Cache::forget("setting_{$key}");
        static::updateOrCreate(
            ['clave' => $key],
            ['valor' => $value ?? '']
        );
    }

    public static function mapaCompleto(): array
    {
        return static::pluck('valor', 'clave')->toArray();
    }
}
