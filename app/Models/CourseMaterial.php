<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class CourseMaterial extends Model
{
    use HasFactory, MapeaApi {
        MapeaApi::fill as fillMapeado;
        MapeaApi::attributesToArray as attributesToArrayMapeado;
    }

    protected $table = 'materiales';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'modulo_id',
        'clase_id',
        'subido_por',
        'titulo',
        'tipo',
        'ruta_archivo',
        'url_externa',
        'tamano_bytes',
        'nivel_peso',
        'resumen_offline',
        'descargas',
    ];

    protected array $mapaApi = [
        'module_id' => 'modulo_id',
        'class_id' => 'clase_id',
        'uploaded_by' => 'subido_por',
        'title' => 'titulo',
        'resource_type' => 'tipo',
        'file_path' => 'ruta_archivo',
        'external_url' => 'url_externa',
        'file_size_bytes' => 'tamano_bytes',
        'bandwidth_tier' => 'nivel_peso',
        'offline_summary' => 'resumen_offline',
        'download_count' => 'descargas',
    ];

    protected function casts(): array
    {
        return [
            'tamano_bytes' => 'integer',
            'descargas' => 'integer',
        ];
    }

    public function fill(array $attributes)
    {
        unset($attributes['course_id'], $attributes['curso_id']);
        return $this->fillMapeado($attributes);
    }

    public function getCourseIdAttribute(): ?int
    {
        if (isset($this->attributes['laravel_through_key'])) {
            return (int) $this->attributes['laravel_through_key'];
        }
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

    public function courseClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class, 'clase_id');
    }

    public function class(): BelongsTo
    {
        return $this->courseClass();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subido_por');
    }
}
