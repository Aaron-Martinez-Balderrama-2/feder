<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SocialOrganization extends Model
{
    use MapeaApi;

    protected $table = 'organizaciones';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'nombre',
        'tipo',
        'municipio',
        'departamento',
        'contacto',
        'telefono',
        'estado',
        'meta_beneficiarios',
        'notas',
    ];

    protected array $mapaApi = [
        'name' => 'nombre',
        'organization_type' => 'tipo',
        'municipality' => 'municipio',
        'department' => 'departamento',
        'contact_name' => 'contacto',
        'contact_phone' => 'telefono',
        'agreement_status' => 'estado',
        'beneficiaries_target' => 'meta_beneficiarios',
        'notes' => 'notas',
    ];

    protected function casts(): array
    {
        return ['meta_beneficiarios' => 'integer'];
    }

    public function entrepreneurProfiles(): HasMany
    {
        return $this->hasMany(EntrepreneurProfile::class, 'organizacion_id');
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'organizacion_id');
    }
}
