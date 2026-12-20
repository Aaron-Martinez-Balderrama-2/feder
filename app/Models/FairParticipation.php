<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class FairParticipation extends Model
{
    use MapeaApi {
        MapeaApi::fill as fillMapeado;
        MapeaApi::attributesToArray as attributesToArrayMapeado;
    }

    protected $table = 'ferias';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'inscripcion_id',
        'proyecto',
        'stand',
        'fecha',
        'lugar',
        'puntaje',
        'estado',
        'observaciones',
        'evaluado_por',
    ];

    protected array $mapaApi = [
        'enrollment_id' => 'inscripcion_id',
        'project_title' => 'proyecto',
        'stand_code' => 'stand',
        'fair_date' => 'fecha',
        'fair_location' => 'lugar',
        'rubric_score' => 'puntaje',
        'participation_status' => 'estado',
        'evaluator_feedback' => 'observaciones',
        'evaluated_by' => 'evaluado_por',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'puntaje' => 'float',
        ];
    }

    public function fill(array $attributes)
    {
        unset($attributes['course_id'], $attributes['curso_id'], $attributes['user_id'], $attributes['usuario_id']);
        return $this->fillMapeado($attributes);
    }

    public function getUserIdAttribute(): ?int
    {
        return $this->relationLoaded('enrollment')
            ? $this->enrollment?->usuario_id
            : ($this->inscripcion_id ? (int) Enrollment::where('id', $this->inscripcion_id)->value('usuario_id') : null);
    }

    public function getCourseIdAttribute(): ?int
    {
        return $this->relationLoaded('enrollment')
            ? $this->enrollment?->curso_id
            : ($this->inscripcion_id ? (int) Enrollment::where('id', $this->inscripcion_id)->value('curso_id') : null);
    }

    public function attributesToArray(): array
    {
        $arr = $this->attributesToArrayMapeado();
        if ($this->exists) {
            $arr['user_id'] = $this->user_id;
            $arr['course_id'] = $this->course_id;
        }
        return $arr;
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'inscripcion_id');
    }

    public function course(): HasOneThrough
    {
        return $this->hasOneThrough(Course::class, Enrollment::class, 'id', 'id', 'inscripcion_id', 'curso_id');
    }

    public function user(): HasOneThrough
    {
        return $this->hasOneThrough(User::class, Enrollment::class, 'id', 'id', 'inscripcion_id', 'usuario_id');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluado_por');
    }
}
