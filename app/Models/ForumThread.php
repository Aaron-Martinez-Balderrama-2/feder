<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class ForumThread extends Model
{
    use MapeaApi {
        MapeaApi::fill as fillMapeado;
        MapeaApi::attributesToArray as attributesToArrayMapeado;
    }

    protected $table = 'hilos';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = ['modulo_id', 'clase_id', 'usuario_id', 'titulo', 'cuerpo', 'fijado', 'resuelto', 'total_respuestas'];

    protected array $mapaApi = [
        'module_id' => 'modulo_id',
        'class_id' => 'clase_id',
        'user_id' => 'usuario_id',
        'title' => 'titulo',
        'body' => 'cuerpo',
        'is_pinned' => 'fijado',
        'is_resolved' => 'resuelto',
        'replies_count' => 'total_respuestas',
    ];

    protected function casts(): array
    {
        return [
            'fijado' => 'boolean',
            'resuelto' => 'boolean',
            'total_respuestas' => 'integer',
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

    public function courseClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class, 'clase_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(ForumReply::class, 'hilo_id')->orderBy('creado_en');
    }
}
