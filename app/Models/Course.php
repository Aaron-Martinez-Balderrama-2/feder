<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Facades\DB;

class Course extends Model
{
    use HasFactory, MapeaApi {
        MapeaApi::fill as fillMapeado;
        MapeaApi::attributesToArray as attributesToArrayMapeado;
    }

    protected $table = 'cursos';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    public const DEFAULT_PHASES = [
        'Modelo de negocio',
        'Finanzas para la empresa',
        'Marketing Digital',
        'Legal',
    ];

    protected $fillable = [
        'categoria_id',
        'periodo_id',
        'organizacion_id',
        'instructor_id',
        'titulo',
        'slug',
        'resumen',
        'descripcion',
        'objetivo',
        'nivel',
        'modalidad',
        'ubicacion',
        'cupo_minimo',
        'cupo_maximo',
        'horas',
        'nota_minima',
        'asistencia_min',
        'requiere_feria',
        'baja_conectividad',
        'color',
        'portada',
        'enlace_meet',
        'enlace_whatsapp',
        'fecha_inicio',
        'fecha_fin',
        'estado',
    ];

    protected array $mapaApi = [
        'category_id' => 'categoria_id',
        'period_id' => 'periodo_id',
        'social_organization_id' => 'organizacion_id',
        'title' => 'titulo',
        'hook' => 'resumen',
        'description' => 'descripcion',
        'outcome' => 'objetivo',
        'level' => 'nivel',
        'modality' => 'modalidad',
        'classroom_location' => 'ubicacion',
        'min_capacity' => 'cupo_minimo',
        'capacity' => 'cupo_maximo',
        'hours_duration' => 'horas',
        'min_passing_score' => 'nota_minima',
        'min_attendance_pct' => 'asistencia_min',
        'requires_fair_participation' => 'requiere_feria',
        'low_bandwidth_mode' => 'baja_conectividad',
        'cover_image' => 'portada',
        'meet_url' => 'enlace_meet',
        'whatsapp_url' => 'enlace_whatsapp',
        'start_date' => 'fecha_inicio',
        'end_date' => 'fecha_fin',
        'status' => 'estado',
    ];

    protected array $valoresBd = [
        'estado' => ['draft' => 'borrador', 'published' => 'publicado', 'archived' => 'archivado'],
    ];

    protected array $valoresApi = [
        'estado' => ['borrador' => 'draft', 'publicado' => 'published', 'archivado' => 'archived'],
    ];

    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
            'cupo_minimo' => 'integer',
            'cupo_maximo' => 'integer',
            'horas' => 'integer',
            'nota_minima' => 'float',
            'asistencia_min' => 'integer',
            'requiere_feria' => 'boolean',
            'baja_conectividad' => 'boolean',
        ];
    }

    public function fill(array $attributes)
    {
        unset($attributes['price'], $attributes['installments_allowed'], $attributes['progress_pct']);
        return $this->fillMapeado($attributes);
    }

    public function getProgressPctAttribute(): int
    {
        if (!$this->exists) {
            return 0;
        }
        return (int) (DB::table('v_progreso_cursos')->where('curso_id', $this->id)->value('progreso_pct') ?? 0);
    }

    public function attributesToArray(): array
    {
        $arr = $this->attributesToArrayMapeado();
        if ($this->exists && array_key_exists('titulo', $this->attributes)) {
            $arr['progress_pct'] = $this->progress_pct;
            $arr['price'] = 0.0;
        }
        return $arr;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'categoria_id');
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class, 'periodo_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(SocialOrganization::class, 'organizacion_id');
    }

    public function prerequisites(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'prerrequisitos', 'curso_id', 'requiere_id')
            ->withPivot('obligatorio', 'notas');
    }

    public function prerequisiteRecords(): HasMany
    {
        return $this->hasMany(CoursePrerequisite::class, 'curso_id');
    }

    public function modules(): HasMany
    {
        return $this->hasMany(CourseModule::class, 'curso_id')->orderBy('orden')->orderBy('id');
    }

    public function classes(): HasManyThrough
    {
        return $this->hasManyThrough(CourseClass::class, CourseModule::class, 'curso_id', 'modulo_id');
    }

    public function materials(): HasManyThrough
    {
        return $this->hasManyThrough(CourseMaterial::class, CourseModule::class, 'curso_id', 'modulo_id');
    }

    public function forumThreads(): HasManyThrough
    {
        return $this->hasManyThrough(ForumThread::class, CourseModule::class, 'curso_id', 'modulo_id');
    }

    public function evaluations(): HasManyThrough
    {
        return $this->hasManyThrough(ModuleEvaluation::class, CourseModule::class, 'curso_id', 'modulo_id');
    }

    public function fairParticipations(): HasManyThrough
    {
        return $this->hasManyThrough(FairParticipation::class, Enrollment::class, 'curso_id', 'inscripcion_id');
    }

    public function certificates(): HasManyThrough
    {
        return $this->hasManyThrough(Certificate::class, Enrollment::class, 'curso_id', 'inscripcion_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'curso_id');
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'inscripciones', 'curso_id', 'usuario_id')
            ->withPivot('id', 'estado', 'inscrito_en', 'completado_en');
    }

    public function getTakenSeatsAttribute(): int
    {
        if (isset($this->attributes['enrollments_count'])) {
            return (int) $this->attributes['enrollments_count'];
        }
        if ($this->relationLoaded('enrollments')) {
            return $this->enrollments->filter(fn ($e) => in_array($e->attributes['estado'] ?? '', ['activa', 'completada'], true))->count();
        }
        return $this->enrollments()->whereIn('estado', ['activa', 'completada'])->count();
    }

    public function getAvailableSeatsAttribute(): int
    {
        return max(0, ((int) $this->cupo_maximo) - $this->taken_seats);
    }

    public function getIsOpenAttribute(): bool
    {
        if (($this->attributes['estado'] ?? '') !== 'publicado') {
            return false;
        }
        if ($this->fecha_fin && $this->fecha_fin->copy()->endOfDay()->isPast()) {
            return false;
        }
        if ($this->progress_pct >= 50) {
            return false;
        }
        return $this->available_seats > 0;
    }

    public function recalculateProgress(): int
    {
        return $this->progress_pct;
    }
}
