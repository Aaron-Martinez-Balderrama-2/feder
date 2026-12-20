<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    use MapeaApi;

    protected $table = 'roles';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = ['clave', 'nombre', 'descripcion', 'es_sistema'];

    protected array $mapaApi = [
        'slug' => 'clave',
        'name' => 'nombre',
        'description' => 'descripcion',
        'is_system' => 'es_sistema',
    ];

    protected array $valoresBd = [
        'clave' => ['participant' => 'participante', 'student' => 'participante'],
    ];

    protected array $valoresApi = [
        'clave' => ['participante' => 'participant'],
    ];

    protected function casts(): array
    {
        return ['es_sistema' => 'boolean'];
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'rol_permiso', 'rol_id', 'permiso_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'rol_id');
    }
}
