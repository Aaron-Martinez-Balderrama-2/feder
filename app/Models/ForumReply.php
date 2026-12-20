<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ForumReply extends Model
{
    use MapeaApi;

    protected $table = 'respuestas';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = ['hilo_id', 'usuario_id', 'cuerpo', 'es_instructor'];

    protected array $mapaApi = [
        'thread_id' => 'hilo_id',
        'user_id' => 'usuario_id',
        'body' => 'cuerpo',
        'is_instructor_answer' => 'es_instructor',
    ];

    protected function casts(): array
    {
        return ['es_instructor' => 'boolean'];
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(ForumThread::class, 'hilo_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
