<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class CourseAttendance extends Model
{
    use HasFactory, MapeaApi {
        MapeaApi::fill as fillMapeado;
        MapeaApi::attributesToArray as attributesToArrayMapeado;
    }

    protected $table = 'asistencias';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = ['inscripcion_id', 'clase_id', 'estado', 'registrado_por', 'creado_en', 'actualizado_en'];

    protected array $mapaApi = [
        'enrollment_id' => 'inscripcion_id',
        'class_id' => 'clase_id',
        'status' => 'estado',
        'recorded_by' => 'registrado_por',
    ];

    protected function casts(): array
    {
        return [
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }

    public function fill(array $attributes)
    {
        unset($attributes['user_id'], $attributes['usuario_id']);
        return $this->fillMapeado($attributes);
    }

    public function getUserIdAttribute(): ?int
    {
        return $this->relationLoaded('enrollment')
            ? $this->enrollment?->usuario_id
            : ($this->inscripcion_id ? (int) Enrollment::where('id', $this->inscripcion_id)->value('usuario_id') : null);
    }

    public function attributesToArray(): array
    {
        $arr = $this->attributesToArrayMapeado();
        $arr['user_id'] = $this->user_id;
        return $arr;
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'inscripcion_id');
    }

    public function user(): HasOneThrough
    {
        return $this->hasOneThrough(User::class, Enrollment::class, 'id', 'id', 'inscripcion_id', 'usuario_id');
    }

    public function courseClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class, 'clase_id');
    }

    public function class(): BelongsTo
    {
        return $this->courseClass();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
