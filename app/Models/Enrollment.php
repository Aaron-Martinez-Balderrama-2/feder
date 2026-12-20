<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Enrollment extends Model
{
    use HasFactory, MapeaApi;

    protected $table = 'inscripciones';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = ['usuario_id', 'curso_id', 'estado', 'inscrito_en', 'completado_en'];

    protected array $mapaApi = [
        'user_id' => 'usuario_id',
        'course_id' => 'curso_id',
        'status' => 'estado',
        'enrolled_at' => 'inscrito_en',
        'completed_at' => 'completado_en',
    ];

    protected array $valoresBd = [
        'estado' => ['active' => 'activa', 'completed' => 'completada', 'cancelled' => 'cancelada'],
    ];

    protected array $valoresApi = [
        'estado' => ['activa' => 'active', 'completada' => 'completed', 'cancelada' => 'cancelled'],
    ];

    protected function casts(): array
    {
        return [
            'inscrito_en' => 'datetime',
            'completado_en' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'curso_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(CourseAttendance::class, 'inscripcion_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(EvaluationAttempt::class, 'inscripcion_id');
    }

    public function fairParticipation(): HasOne
    {
        return $this->hasOne(FairParticipation::class, 'inscripcion_id');
    }

    public function certificate(): HasOne
    {
        return $this->hasOne(Certificate::class, 'inscripcion_id');
    }
}
