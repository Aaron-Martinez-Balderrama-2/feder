<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EntrepreneurProfile extends Model
{
    use MapeaApi;

    protected $table = 'emprendimientos';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'usuario_id',
        'organizacion_id',
        'nombre',
        'rubro',
        'etapa',
        'empleados',
        'rango_ingreso',
        'municipio',
        'grupo_vulnerable',
        'notas_impacto',
        'verificado_por',
        'verificado_en',
    ];

    protected array $mapaApi = [
        'user_id' => 'usuario_id',
        'social_organization_id' => 'organizacion_id',
        'business_name' => 'nombre',
        'sector' => 'rubro',
        'business_stage' => 'etapa',
        'employees_count' => 'empleados',
        'monthly_income_range' => 'rango_ingreso',
        'municipality' => 'municipio',
        'vulnerability_group' => 'grupo_vulnerable',
        'social_impact_notes' => 'notas_impacto',
        'verified_by' => 'verificado_por',
        'verified_at' => 'verificado_en',
    ];

    protected function casts(): array
    {
        return [
            'empleados' => 'integer',
            'verificado_en' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function socialOrganization(): BelongsTo
    {
        return $this->belongsTo(SocialOrganization::class, 'organizacion_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verificado_por');
    }
}
