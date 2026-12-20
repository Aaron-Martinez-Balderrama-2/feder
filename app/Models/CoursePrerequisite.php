<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CoursePrerequisite extends Model
{
    use MapeaApi;

    protected $table = 'prerrequisitos';
    public $incrementing = false;
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = null;

    protected $fillable = ['curso_id', 'requiere_id', 'obligatorio', 'notas'];

    protected array $mapaApi = [
        'course_id' => 'curso_id',
        'prerequisite_course_id' => 'requiere_id',
        'is_mandatory' => 'obligatorio',
        'notes' => 'notas',
    ];

    protected function casts(): array
    {
        return ['obligatorio' => 'boolean'];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'curso_id');
    }

    public function prerequisiteCourse(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'requiere_id');
    }
}
