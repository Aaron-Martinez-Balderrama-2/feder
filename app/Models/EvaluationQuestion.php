<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvaluationQuestion extends Model
{
    use MapeaApi {
        MapeaApi::fill as fillMapeado;
        MapeaApi::attributesToArray as attributesToArrayMapeado;
    }

    protected $table = 'preguntas';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = ['evaluacion_id', 'enunciado', 'tipo', 'puntos', 'explicacion', 'orden'];

    protected array $mapaApi = [
        'evaluation_id' => 'evaluacion_id',
        'question_text' => 'enunciado',
        'question_type' => 'tipo',
        'points' => 'puntos',
        'explanation' => 'explicacion',
        'position' => 'orden',
    ];

    protected array $valoresBd = [
        'tipo' => ['multiple_choice' => 'opcion_multiple', 'true_false' => 'verdadero_falso'],
    ];

    protected array $valoresApi = [
        'tipo' => ['opcion_multiple' => 'multiple_choice', 'verdadero_falso' => 'true_false'],
    ];

    protected ?array $pendingOptions = null;
    protected ?string $pendingCorrect = null;

    protected function casts(): array
    {
        return [
            'puntos' => 'float',
            'orden' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (EvaluationQuestion $q) {
            if ($q->pendingOptions !== null) {
                $opts = $q->pendingOptions;
                $correct = $q->pendingCorrect;
                $q->pendingOptions = null;
                $q->pendingCorrect = null;
                $q->syncOptions($opts, $correct ?? '');
            }
        });
    }

    public function fill(array $attributes)
    {
        if (array_key_exists('options', $attributes)) {
            $this->pendingOptions = is_array($attributes['options']) ? $attributes['options'] : [];
            unset($attributes['options']);
        }
        if (array_key_exists('correct_option', $attributes)) {
            $this->pendingCorrect = (string) $attributes['correct_option'];
            unset($attributes['correct_option']);
        }
        return $this->fillMapeado($attributes);
    }

    public function syncOptions(array $options, string $correctKey): void
    {
        $this->optionRecords()->delete();
        $normCorrect = mb_strtoupper(trim($correctKey));
        foreach (array_values($options) as $idx => $opt) {
            $key = is_array($opt) ? (string) ($opt['key'] ?? chr(65 + $idx)) : chr(65 + $idx);
            $text = is_array($opt) ? (string) ($opt['text'] ?? '') : (string) $opt;
            QuestionOption::create([
                'pregunta_id' => $this->id,
                'clave' => $key,
                'texto' => $text,
                'es_correcta' => mb_strtoupper(trim($key)) === $normCorrect,
                'orden' => $idx + 1,
            ]);
        }
        $this->unsetRelation('optionRecords');
    }

    public function getOptionsAttribute(): array
    {
        $rows = $this->relationLoaded('optionRecords') ? $this->optionRecords : $this->optionRecords()->get();
        return $rows->map(fn (QuestionOption $o) => ['key' => $o->clave, 'text' => $o->texto])->values()->all();
    }

    public function getCorrectOptionAttribute(): string
    {
        $rows = $this->relationLoaded('optionRecords') ? $this->optionRecords : $this->optionRecords()->get();
        $found = $rows->firstWhere('es_correcta', true);
        return $found ? $found->clave : '';
    }

    public function attributesToArray(): array
    {
        $arr = $this->attributesToArrayMapeado();
        if ($this->exists) {
            $arr['options'] = $this->options;
            $arr['correct_option'] = $this->correct_option;
        }
        return $arr;
    }

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(ModuleEvaluation::class, 'evaluacion_id');
    }

    public function optionRecords(): HasMany
    {
        return $this->hasMany(QuestionOption::class, 'pregunta_id')->orderBy('orden')->orderBy('id');
    }
}
