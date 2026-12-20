<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class ModuleEvaluation extends Model
{
    use MapeaApi {
        MapeaApi::fill as fillMapeado;
        MapeaApi::attributesToArray as attributesToArrayMapeado;
    }

    protected $table = 'evaluaciones';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = ['modulo_id', 'titulo', 'instrucciones', 'nota_minima', 'max_intentos', 'publicada'];

    protected array $mapaApi = [
        'module_id' => 'modulo_id',
        'title' => 'titulo',
        'instructions' => 'instrucciones',
        'passing_score' => 'nota_minima',
        'max_attempts' => 'max_intentos',
        'is_published' => 'publicada',
    ];

    protected function casts(): array
    {
        return [
            'nota_minima' => 'float',
            'max_intentos' => 'integer',
            'publicada' => 'boolean',
        ];
    }

    public function fill(array $attributes)
    {
        unset($attributes['course_id'], $attributes['curso_id']);
        return $this->fillMapeado($attributes);
    }

    public function getCourseIdAttribute(): ?int
    {
        return $this->relationLoaded('module')
            ? $this->module?->curso_id
            : ($this->modulo_id ? (int) CourseModule::where('id', $this->modulo_id)->value('curso_id') : null);
    }

    public function attributesToArray(): array
    {
        $arr = $this->attributesToArrayMapeado();
        $arr['course_id'] = $this->course_id;
        return $arr;
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(CourseModule::class, 'modulo_id');
    }

    public function course(): HasOneThrough
    {
        return $this->hasOneThrough(Course::class, CourseModule::class, 'id', 'id', 'modulo_id', 'curso_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(EvaluationQuestion::class, 'evaluacion_id')->orderBy('orden')->orderBy('id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(EvaluationAttempt::class, 'evaluacion_id');
    }
}
