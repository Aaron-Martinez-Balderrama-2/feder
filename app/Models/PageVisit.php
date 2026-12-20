<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;

class PageVisit extends Model
{
    use MapeaApi;

    protected $table = 'visitas';
    public $timestamps = false;

    protected $fillable = ['ruta', 'titulo', 'total', 'ultima_visita'];

    protected array $mapaApi = [
        'page_path' => 'ruta',
        'page_title' => 'titulo',
        'hits_count' => 'total',
        'last_visited_at' => 'ultima_visita',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'integer',
            'ultima_visita' => 'datetime',
        ];
    }
}
