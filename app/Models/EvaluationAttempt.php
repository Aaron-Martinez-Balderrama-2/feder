<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class EvaluationAttempt extends Model
{
    use MapeaApi {
        MapeaApi::fill as fillMapeado;
        MapeaApi::attributesToArray as attributesToArrayMapeado;
    }

    protected $table = 'intentos';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = ['evaluacion_id', 'inscripcion_id', 'puntaje', 'puntaje_max', 'aprobado', 'enviado_en'];

    protected array $mapaApi = [
        'evaluation_id' => 'evaluacion_id',
        'enrollment_id' => 'inscripcion_id',
        'score' => 'puntaje',
        'max_score' => 'puntaje_max',
        'passed' => 'aprobado',
        'submitted_at' => 'enviado_en',
    ];

    protected ?array $pendingAnswers = null;

    protected function casts(): array
    {
        return [
            'puntaje' => 'float',
            'puntaje_max' => 'float',
            'aprobado' => 'boolean',
            'enviado_en' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (EvaluationAttempt $a) {
            if ($a->pendingAnswers !== null) {
                $ans = $a->pendingAnswers;
                $a->pendingAnswers = null;
                $a->syncAnswers($ans);
            }
        });
    }

    public function fill(array $attributes)
    {
        if (array_key_exists('answers', $attributes)) {
            $this->pendingAnswers = is_array($attributes['answers']) ? $attributes['answers'] : [];
            unset($attributes['answers']);
        }
        unset($attributes['user_id'], $attributes['usuario_id'], $attributes['percentage']);
        return $this->fillMapeado($attributes);
    }

    public function syncAnswers(array $answers): void
    {
        $this->answerRecords()->delete();
        foreach ($answers as $qId => $claveElegida) {
            $preguntaId = (int) $qId;
            if ($preguntaId <= 0 || !EvaluationQuestion::where('id', $preguntaId)->exists()) {
                continue;
            }
            $opcionId = null;
            if (is_string($claveElegida) && trim($claveElegida) !== '') {
                $opcionId = QuestionOption::where('pregunta_id', $preguntaId)
                    ->whereRaw('UPPER(clave) = ?', [mb_strtoupper(trim($claveElegida))])
                    ->value('id');
            }
            AttemptAnswer::create([
                'intento_id' => $this->id,
                'pregunta_id' => $preguntaId,
                'opcion_id' => $opcionId,
            ]);
        }
        $this->unsetRelation('answerRecords');
    }

    public function getPercentageAttribute(): float
    {
        $max = (float) ($this->attributes['puntaje_max'] ?? 0);
        if ($max <= 0) {
            return 0.0;
        }
        return round(((float) ($this->attributes['puntaje'] ?? 0) / $max) * 100, 2);
    }

    public function getUserIdAttribute(): ?int
    {
        return $this->relationLoaded('enrollment')
            ? $this->enrollment?->usuario_id
            : ($this->inscripcion_id ? (int) Enrollment::where('id', $this->inscripcion_id)->value('usuario_id') : null);
    }

    public function getAnswersAttribute(): array
    {
        $rows = $this->relationLoaded('answerRecords')
            ? $this->answerRecords
            : $this->answerRecords()->with('option')->get();
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r->pregunta_id] = $r->option?->clave ?? '';
        }
        return $out;
    }

    public function attributesToArray(): array
    {
        $arr = $this->attributesToArrayMapeado();
        if ($this->exists) {
            $arr['percentage'] = $this->percentage;
            $arr['user_id'] = $this->user_id;
            $arr['answers'] = $this->answers;
        }
        return $arr;
    }

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(ModuleEvaluation::class, 'evaluacion_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'inscripcion_id');
    }

    public function user(): HasOneThrough
    {
        return $this->hasOneThrough(User::class, Enrollment::class, 'id', 'id', 'inscripcion_id', 'usuario_id');
    }

    public function answerRecords(): HasMany
    {
        return $this->hasMany(AttemptAnswer::class, 'intento_id');
    }
}
