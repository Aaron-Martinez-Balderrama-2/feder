<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use MapeaApi;

    protected $table = 'bitacora';
    public $timestamps = false;

    protected $fillable = [
        'usuario_id',
        'canal',
        'correo_origen',
        'evento',
        'recurso',
        'detalle',
        'ip',
        'agente',
        'metodo_http',
        'ruta',
        'codigo_http',
        'creado_en',
    ];

    protected array $mapaApi = [
        'user_id' => 'usuario_id',
        'channel' => 'canal',
        'email_attempted' => 'correo_origen',
        'event_type' => 'evento',
        'resource' => 'recurso',
        'action_detail' => 'detalle',
        'ip_address' => 'ip',
        'user_agent' => 'agente',
        'http_method' => 'metodo_http',
        'route_path' => 'ruta',
        'status_code' => 'codigo_http',
        'created_at' => 'creado_en',
    ];

    protected function casts(): array
    {
        return [
            'codigo_http' => 'integer',
            'creado_en' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public static function record(
        string $eventType,
        string $resource,
        ?string $detail = null,
        ?int $userId = null,
        ?string $emailAttempted = null,
        int $statusCode = 200,
        string $channel = 'web'
    ): self {
        $req = request();
        return static::create([
            'usuario_id' => $userId ?? auth()->id(),
            'canal' => $channel,
            'correo_origen' => $emailAttempted,
            'evento' => $eventType,
            'recurso' => $resource,
            'detalle' => $detail,
            'ip' => $req?->ip(),
            'agente' => mb_substr((string) ($req?->userAgent() ?? ''), 0, 250),
            'metodo_http' => $req?->method(),
            'ruta' => mb_substr('/' . ltrim((string) ($req?->path() ?? ''), '/'), 0, 175),
            'codigo_http' => $statusCode,
            'creado_en' => now(),
        ]);
    }
}
