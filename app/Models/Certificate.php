<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class Certificate extends Model
{
    use MapeaApi {
        MapeaApi::fill as fillMapeado;
        MapeaApi::attributesToArray as attributesToArrayMapeado;
    }

    protected $table = 'certificados';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'inscripcion_id',
        'codigo_qr',
        'emitido_por',
        'nota_final',
        'asistencia_pct',
        'horas',
        'archivo',
        'estado',
        'emitido_en',
    ];

    protected array $mapaApi = [
        'enrollment_id' => 'inscripcion_id',
        'verification_code' => 'codigo_qr',
        'issued_by' => 'emitido_por',
        'final_grade' => 'nota_final',
        'attendance_pct' => 'asistencia_pct',
        'hours_completed' => 'horas',
        'custom_file_path' => 'archivo',
        'status' => 'estado',
        'issued_at' => 'emitido_en',
    ];

    protected array $valoresBd = [
        'estado' => ['valid' => 'valido', 'revoked' => 'revocado'],
    ];

    protected array $valoresApi = [
        'estado' => ['valido' => 'valid', 'revocado' => 'revoked'],
    ];

    protected function casts(): array
    {
        return [
            'nota_final' => 'float',
            'asistencia_pct' => 'integer',
            'horas' => 'integer',
            'emitido_en' => 'datetime',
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

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'emitido_por');
    }
}
