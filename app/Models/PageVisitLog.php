<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;

class PageVisitLog extends Model
{
    use MapeaApi;

    protected $table = 'visitas_detalle';
    public $timestamps = false;

    protected $fillable = ['ruta', 'titulo', 'usuario_id', 'ip', 'agente', 'visitado_en'];

    protected array $mapaApi = [
        'page_path' => 'ruta',
        'page_title' => 'titulo',
        'user_id' => 'usuario_id',
        'ip_address' => 'ip',
        'user_agent' => 'agente',
        'visited_at' => 'visitado_en',
    ];

    protected function casts(): array
    {
        return ['visitado_en' => 'datetime'];
    }
}
