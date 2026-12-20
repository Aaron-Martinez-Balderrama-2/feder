<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicPeriod extends Model
{
    use MapeaApi;

    protected $table = 'periodos';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = ['nombre', 'codigo', 'fecha_inicio', 'fecha_fin', 'activo'];

    protected array $mapaApi = [
        'name' => 'nombre',
        'code' => 'codigo',
        'start_date' => 'fecha_inicio',
        'end_date' => 'fecha_fin',
        'is_active' => 'activo',
    ];

    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
            'activo' => 'boolean',
        ];
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'periodo_id');
    }
}
