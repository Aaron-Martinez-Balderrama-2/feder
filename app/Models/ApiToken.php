<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiToken extends Model
{
    use MapeaApi;

    protected $table = 'tokens';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = null;

    protected $fillable = ['usuario_id', 'nombre', 'token_hash', 'ip', 'agente', 'ultimo_uso', 'expira_en'];

    protected array $mapaApi = [
        'user_id' => 'usuario_id',
        'name' => 'nombre',
        'ip_address' => 'ip',
        'user_agent' => 'agente',
        'last_used_at' => 'ultimo_uso',
        'expires_at' => 'expira_en',
    ];

    protected function casts(): array
    {
        return [
            'ultimo_uso' => 'datetime',
            'expira_en' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
