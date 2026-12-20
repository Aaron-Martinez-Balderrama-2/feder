<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttemptAnswer extends Model
{
    protected $table = 'respuestas_intento';
    public $timestamps = false;
    public $incrementing = false;

    protected $fillable = [
        'intento_id',
        'pregunta_id',
        'opcion_id',
    ];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(EvaluationAttempt::class, 'intento_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(EvaluationQuestion::class, 'pregunta_id');
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(QuestionOption::class, 'opcion_id');
    }
}
