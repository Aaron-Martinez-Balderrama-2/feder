<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseModule extends Model
{
    use HasFactory, MapeaApi;

    protected $table = 'modulos';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'curso_id',
        'previo_id',
        'titulo',
        'descripcion',
        'orden',
        'peso',
        'completado',
        'completado_en',
    ];

    protected array $mapaApi = [
        'course_id' => 'curso_id',
        'prerequisite_module_id' => 'previo_id',
        'title' => 'titulo',
        'description' => 'descripcion',
        'position' => 'orden',
        'weight_pct' => 'peso',
        'is_completed' => 'completado',
        'completed_at' => 'completado_en',
    ];

    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'peso' => 'integer',
            'completado' => 'boolean',
            'completado_en' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'curso_id');
    }

    public function prerequisiteModule(): BelongsTo
    {
        return $this->belongsTo(CourseModule::class, 'previo_id');
    }

    public function classes(): HasMany
    {
        return $this->hasMany(CourseClass::class, 'modulo_id')->orderBy('orden')->orderBy('id');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(CourseMaterial::class, 'modulo_id');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(ModuleEvaluation::class, 'modulo_id');
    }
}
