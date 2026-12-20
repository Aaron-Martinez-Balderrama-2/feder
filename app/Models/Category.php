<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasFactory, MapeaApi;

    protected $table = 'categorias';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = ['nombre', 'slug', 'icono', 'descripcion', 'activo'];

    protected array $mapaApi = [
        'name' => 'nombre',
        'icon' => 'icono',
        'description' => 'descripcion',
        'is_active' => 'activo',
    ];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'categoria_id');
    }
}
