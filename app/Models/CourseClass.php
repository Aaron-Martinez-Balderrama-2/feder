<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseClass extends Model
{
    use HasFactory, MapeaApi;

    protected $table = 'clases';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'modulo_id',
        'titulo',
        'descripcion',
        'orden',
        'programada_en',
        'asistencia_abre',
        'asistencia_cierra',
        'codigo_asistencia',
        'resumen_ligero',
        'completada',
        'completada_en',
    ];

    protected array $mapaApi = [
        'module_id' => 'modulo_id',
        'title' => 'titulo',
        'description' => 'descripcion',
        'position' => 'orden',
        'scheduled_at' => 'programada_en',
        'attendance_opens_at' => 'asistencia_abre',
        'attendance_expires_at' => 'asistencia_cierra',
        'attendance_code' => 'codigo_asistencia',
        'summary_light_text' => 'resumen_ligero',
        'is_completed' => 'completada',
        'completed_at' => 'completada_en',
    ];

    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'completada' => 'boolean',
            'programada_en' => 'datetime',
            'asistencia_abre' => 'datetime',
            'asistencia_cierra' => 'datetime',
            'completada_en' => 'datetime',
        ];
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(CourseModule::class, 'modulo_id');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(CourseMaterial::class, 'clase_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(CourseAttendance::class, 'clase_id');
    }

    public function forumThreads(): HasMany
    {
        return $this->hasMany(ForumThread::class, 'clase_id');
    }

    public function getIsAttendanceActiveAttribute(): bool
    {
        if (!$this->asistencia_cierra || !$this->asistencia_cierra->isFuture()) {
            return false;
        }
        if ($this->asistencia_abre && $this->asistencia_abre->isFuture()) {
            return false;
        }
        return true;
    }
}
