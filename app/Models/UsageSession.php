<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UsageSession extends Model
{
    use MapeaApi;

    protected $table = 'sesiones_uso';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = ['usuario_id', 'curso_id', 'fecha', 'segundos', 'latidos', 'ultima_ruta', 'ultimo_latido'];

    protected array $mapaApi = [
        'user_id' => 'usuario_id',
        'course_id' => 'curso_id',
        'session_date' => 'fecha',
        'seconds_spent' => 'segundos',
        'pings_count' => 'latidos',
        'last_path' => 'ultima_ruta',
        'last_ping_at' => 'ultimo_latido',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'segundos' => 'integer',
            'latidos' => 'integer',
            'ultimo_latido' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'curso_id');
    }
}
