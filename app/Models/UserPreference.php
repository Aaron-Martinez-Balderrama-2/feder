<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPreference extends Model
{
    use MapeaApi;

    protected $table = 'preferencias';
    protected $primaryKey = 'usuario_id';
    public $incrementing = false;
    public const CREATED_AT = null;
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'usuario_id',
        'tema',
        'modo_color',
        'escala_fuente',
        'alto_contraste',
        'avatar',
    ];

    protected array $mapaApi = [
        'user_id' => 'usuario_id',
        'preferred_theme' => 'tema',
        'preferred_color_mode' => 'modo_color',
        'font_scale' => 'escala_fuente',
        'high_contrast' => 'alto_contraste',
    ];

    protected array $valoresBd = [
        'modo_color' => ['light' => 'claro', 'dark' => 'oscuro', 'auto' => 'auto'],
    ];

    protected array $valoresApi = [
        'modo_color' => ['claro' => 'light', 'oscuro' => 'dark', 'auto' => 'auto'],
    ];

    protected function casts(): array
    {
        return [
            'escala_fuente' => 'float',
            'alto_contraste' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
