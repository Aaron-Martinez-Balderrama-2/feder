<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuItem extends Model
{
    use MapeaApi {
        MapeaApi::fill as fillMapeado;
        MapeaApi::attributesToArray as attributesToArrayMapeado;
    }

    protected $table = 'menus';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = ['permiso_id', 'etiqueta', 'ruta', 'icono', 'seccion', 'orden', 'activo'];

    protected array $mapaApi = [
        'permission_id' => 'permiso_id',
        'label' => 'etiqueta',
        'route_path' => 'ruta',
        'icon' => 'icono',
        'section' => 'seccion',
        'sort_order' => 'orden',
        'is_active' => 'activo',
    ];

    protected array $valoresBd = [
        'seccion' => ['main' => 'principal', 'workspace' => 'espacio', 'management' => 'gestion'],
    ];

    protected array $valoresApi = [
        'seccion' => ['principal' => 'main', 'espacio' => 'workspace', 'gestion' => 'management'],
    ];

    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'activo' => 'boolean',
        ];
    }

    public function fill(array $attributes)
    {
        if (array_key_exists('permission_slug', $attributes)) {
            $slug = $attributes['permission_slug'];
            $attributes['permiso_id'] = $slug ? Permission::where('clave', $slug)->value('id') : null;
            unset($attributes['permission_slug']);
        }
        return $this->fillMapeado($attributes);
    }

    public function getPermissionSlugAttribute(): ?string
    {
        if (!$this->permiso_id) {
            return null;
        }
        if ($this->relationLoaded('permission')) {
            return $this->permission?->clave;
        }
        return Permission::where('id', $this->permiso_id)->value('clave');
    }

    public function attributesToArray(): array
    {
        $arr = $this->attributesToArrayMapeado();
        $arr['permission_slug'] = $this->permission_slug;
        return $arr;
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class, 'permiso_id');
    }
}
