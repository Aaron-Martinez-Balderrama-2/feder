<?php

namespace App\Models;

use App\Models\Concerns\MapeaApi;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    use HasFactory, Notifiable, MapeaApi {
        MapeaApi::fill as fillMapeado;
        MapeaApi::setAttribute as setAttributeMapeado;
        MapeaApi::attributesToArray as attributesToArrayMapeado;
    }

    protected $table = 'usuarios';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'rol_id',
        'ci',
        'nombres',
        'apellidos',
        'correo',
        'clave_hash',
        'telefono',
        'direccion',
        'ciudad',
        'fecha_nacimiento',
        'genero',
        'nivel_educativo',
        'foto',
        'activo',
        'ultimo_acceso',
        'correo_verificado_en',
    ];

    protected $hidden = [
        'clave_hash',
        'token_recordar',
        'password',
        'remember_token',
    ];

    protected array $mapaApi = [
        'role_id' => 'rol_id',
        'id_document' => 'ci',
        'email' => 'correo',
        'password' => 'clave_hash',
        'phone' => 'telefono',
        'address' => 'direccion',
        'city' => 'ciudad',
        'birth_date' => 'fecha_nacimiento',
        'gender' => 'genero',
        'education_level' => 'nivel_educativo',
        'profile_picture' => 'foto',
        'is_active' => 'activo',
        'last_seen_at' => 'ultimo_acceso',
        'email_verified_at' => 'correo_verificado_en',
        'remember_token' => 'token_recordar',
    ];

    protected array $pendingPrefs = [];

    protected function casts(): array
    {
        return [
            'correo_verificado_en' => 'datetime',
            'fecha_nacimiento' => 'date',
            'ultimo_acceso' => 'datetime',
            'activo' => 'boolean',
            'clave_hash' => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (User $user) {
            if (!empty($user->pendingPrefs)) {
                $prefs = $user->pendingPrefs;
                $user->pendingPrefs = [];
                $user->preference()->updateOrCreate(
                    ['usuario_id' => $user->id],
                    $prefs
                );
                $user->unsetRelation('preference');
            }
        });
    }

    public function getAuthPasswordName(): string
    {
        return 'clave_hash';
    }

    public function getAuthPassword(): string
    {
        return (string) ($this->attributes['clave_hash'] ?? '');
    }

    public function getRememberTokenName(): string
    {
        return 'token_recordar';
    }

    public function getEmailForPasswordReset(): string
    {
        return (string) ($this->attributes['correo'] ?? '');
    }

    public function fill(array $attributes)
    {
        if (array_key_exists('name', $attributes) && !array_key_exists('nombres', $attributes)) {
            [$nombres, $apellidos] = self::separarNombre((string) $attributes['name']);
            $attributes['nombres'] = $nombres;
            $attributes['apellidos'] = $apellidos;
            unset($attributes['name']);
        }

        if (array_key_exists('role', $attributes) && !array_key_exists('rol_id', $attributes) && !array_key_exists('role_id', $attributes)) {
            $clave = self::normalizarClaveRolBd((string) $attributes['role']);
            $rolId = Role::where('clave', $clave)->value('id');
            if ($rolId) {
                $attributes['rol_id'] = $rolId;
            }
            unset($attributes['role']);
        } else {
            unset($attributes['role']);
        }

        $prefMap = [
            'preferred_theme' => 'tema',
            'preferred_color_mode' => 'modo_color',
            'font_scale' => 'escala_fuente',
            'high_contrast' => 'alto_contraste',
            'avatar' => 'avatar',
            'tema' => 'tema',
            'modo_color' => 'modo_color',
            'escala_fuente' => 'escala_fuente',
            'alto_contraste' => 'alto_contraste',
        ];
        foreach ($prefMap as $inKey => $colPref) {
            if (array_key_exists($inKey, $attributes)) {
                $val = $attributes[$inKey];
                if ($colPref === 'modo_color') {
                    $val = match ($val) {
                        'light' => 'claro',
                        'dark' => 'oscuro',
                        default => $val ?: 'auto',
                    };
                }
                if ($colPref === 'avatar' && ($val === null || str_contains((string) $val, '/'))) {
                    $val = 'aurora';
                }
                $this->pendingPrefs[$colPref] = $val;
                unset($attributes[$inKey]);
            }
        }

        if (array_key_exists('gender', $attributes)) {
            $attributes['genero'] = self::normalizarGeneroBd($attributes['gender']);
            unset($attributes['gender']);
        } elseif (array_key_exists('genero', $attributes)) {
            $attributes['genero'] = self::normalizarGeneroBd($attributes['genero']);
        }

        unset($attributes['total_active_seconds']);

        return $this->fillMapeado($attributes);
    }

    public function setAttribute($key, $value)
    {
        if ($key === 'name') {
            [$nombres, $apellidos] = self::separarNombre((string) $value);
            $this->attributes['nombres'] = $nombres;
            $this->attributes['apellidos'] = $apellidos;
            return $this;
        }
        if ($key === 'role') {
            $clave = self::normalizarClaveRolBd((string) $value);
            $rolId = Role::where('clave', $clave)->value('id');
            if ($rolId) {
                $this->attributes['rol_id'] = $rolId;
            }
            return $this;
        }
        if ($key === 'gender' || $key === 'genero') {
            $this->attributes['genero'] = self::normalizarGeneroBd($value);
            return $this;
        }
        if (in_array($key, ['preferred_theme', 'preferred_color_mode', 'font_scale', 'high_contrast', 'avatar'], true)) {
            $this->fill([$key => $value]);
            return $this;
        }

        return $this->setAttributeMapeado($key, $value);
    }

    public static function separarNombre(string $nombreCompleto): array
    {
        $limpio = trim(preg_replace('/\s+/u', ' ', $nombreCompleto) ?? '');
        if ($limpio === '') {
            return ['Usuario', ''];
        }
        $partes = explode(' ', $limpio);
        if (count($partes) === 1) {
            return [$partes[0], ''];
        }
        if (count($partes) === 2) {
            return [$partes[0], $partes[1]];
        }
        $corte = (int) ceil(count($partes) / 2);
        return [
            implode(' ', array_slice($partes, 0, $corte)),
            implode(' ', array_slice($partes, $corte)),
        ];
    }

    public static function normalizarClaveRolBd(string $rol): string
    {
        $r = mb_strtolower(trim($rol));
        return match ($r) {
            'student', 'participant', 'participante', 'emprendedor' => 'participante',
            'instructor', 'docente', 'disertante' => 'instructor',
            'director' => 'director',
            'admin', 'administrador' => 'admin',
            default => 'participante',
        };
    }

    public static function normalizarGeneroBd(?string $genero): ?string
    {
        if ($genero === null || trim($genero) === '') {
            return null;
        }
        $g = mb_strtolower(trim($genero));
        return match ($g) {
            'masculino', 'm', 'hombre' => 'masculino',
            'femenino', 'f', 'mujer' => 'femenino',
            'otro', 'o' => 'otro',
            default => null,
        };
    }

    public static function formatoGeneroApi(?string $genero): ?string
    {
        return match ($genero) {
            'masculino' => 'Masculino',
            'femenino' => 'Femenino',
            'otro' => 'Otro',
            default => null,
        };
    }

    public function getNameAttribute(): string
    {
        return trim(($this->attributes['nombres'] ?? '') . ' ' . ($this->attributes['apellidos'] ?? ''));
    }

    public function getRoleAttribute(): string
    {
        $clave = $this->relationLoaded('roleModel')
            ? $this->roleModel?->attributes['clave'] ?? null
            : ($this->rol_id ? Role::where('id', $this->rol_id)->value('clave') : null);

        return $clave === 'participante' ? 'participant' : ($clave ?: 'participant');
    }

    public function getGenderAttribute(): ?string
    {
        return self::formatoGeneroApi($this->attributes['genero'] ?? null);
    }

    public function getPreferredThemeAttribute(): string
    {
        return $this->preference?->tema ?? 'adultos';
    }

    public function getPreferredColorModeAttribute(): string
    {
        return $this->preference?->preferred_color_mode ?? 'auto';
    }

    public function getFontScaleAttribute(): float
    {
        return (float) ($this->preference?->escala_fuente ?? 1.0);
    }

    public function getHighContrastAttribute(): bool
    {
        return (bool) ($this->preference?->alto_contraste ?? false);
    }

    public function getTotalActiveSecondsAttribute(): int
    {
        if (!$this->exists) {
            return 0;
        }
        return (int) (DB::table('v_tiempo_usuarios')->where('usuario_id', $this->id)->value('total_segundos') ?? 0);
    }

    public function attributesToArray(): array
    {
        $arr = $this->attributesToArrayMapeado();
        if (array_key_exists('nombres', $this->attributes) || array_key_exists('apellidos', $this->attributes)) {
            $arr['name'] = $this->name;
            $arr['first_name'] = $this->attributes['nombres'] ?? '';
            $arr['last_name'] = $this->attributes['apellidos'] ?? '';
            unset($arr['nombres'], $arr['apellidos']);
        }
        if (array_key_exists('rol_id', $this->attributes)) {
            $arr['role'] = $this->role;
        }
        if (array_key_exists('gender', $arr)) {
            $arr['gender'] = self::formatoGeneroApi($this->attributes['genero'] ?? null);
        }
        if ($this->relationLoaded('preference') && $this->preference) {
            $arr['preferred_theme'] = $this->preference->tema;
            $arr['preferred_color_mode'] = $this->preference->preferred_color_mode;
            $arr['font_scale'] = (float) $this->preference->escala_fuente;
            $arr['high_contrast'] = (bool) $this->preference->alto_contraste;
            $arr['avatar'] = $this->preference->avatar;
        }
        return $arr;
    }

    public function roleModel(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'rol_id');
    }

    public function preference(): HasOne
    {
        return $this->hasOne(UserPreference::class, 'usuario_id');
    }

    public function entrepreneurProfile(): HasOne
    {
        return $this->hasOne(EntrepreneurProfile::class, 'usuario_id');
    }

    public function instructedCourses(): HasMany
    {
        return $this->hasMany(Course::class, 'instructor_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'usuario_id');
    }

    public function enrolledCourses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'inscripciones', 'usuario_id', 'curso_id')
            ->withPivot('id', 'estado', 'inscrito_en', 'completado_en');
    }

    public function attendances(): HasManyThrough
    {
        return $this->hasManyThrough(CourseAttendance::class, Enrollment::class, 'usuario_id', 'inscripcion_id');
    }

    public function certificates(): HasManyThrough
    {
        return $this->hasManyThrough(Certificate::class, Enrollment::class, 'usuario_id', 'inscripcion_id');
    }

    public function usageSessions(): HasMany
    {
        return $this->hasMany(UsageSession::class, 'usuario_id');
    }

    public function normalizedRole(): string
    {
        return $this->role;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isDirector(): bool
    {
        return $this->role === 'director';
    }

    public function isInstructor(): bool
    {
        return $this->role === 'instructor';
    }

    public function isParticipant(): bool
    {
        return $this->role === 'participant';
    }

    public function permissionSlugs(): array
    {
        if ($this->isAdmin()) {
            return Cache::remember(
                'rbac_role_perms_admin',
                60,
                fn () => Permission::pluck('clave')->all()
            );
        }

        $clave = self::normalizarClaveRolBd($this->role);
        return Cache::remember("rbac_role_perms_{$clave}", 60, function () use ($clave) {
            $roleObj = $this->relationLoaded('roleModel') && $this->roleModel
                ? $this->roleModel->loadMissing('permissions')
                : Role::with('permissions')->where('clave', $clave)->first();

            return $roleObj ? $roleObj->permissions->pluck('clave')->all() : [];
        });
    }

    public static function forgetRolePermissionsCache(string $slug): void
    {
        $clave = self::normalizarClaveRolBd($slug);
        Cache::forget("rbac_role_perms_{$clave}");
        Cache::forget("rbac_role_perms_{$slug}");
        Cache::forget('rbac_role_perms_admin');
    }

    public function hasPermission(string $permissionSlug): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        return in_array($permissionSlug, $this->permissionSlugs(), true);
    }

    public function getInitialsAttribute(): string
    {
        $n = trim((string) ($this->attributes['nombres'] ?? ''));
        $a = trim((string) ($this->attributes['apellidos'] ?? ''));
        $i = mb_substr($n, 0, 1) . mb_substr($a !== '' ? $a : mb_substr($n, 1, 1), 0, 1);
        return mb_strtoupper($i ?: '?');
    }
}
