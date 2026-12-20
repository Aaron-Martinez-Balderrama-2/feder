<?php

namespace App\Models\Concerns;

trait MapeaApi
{
    protected function mapaApiCompleto(): array
    {
        $mapa = property_exists($this, 'mapaApi') ? $this->mapaApi : [];

        if (defined(static::class . '::CREATED_AT') && static::CREATED_AT === 'creado_en' && !isset($mapa['created_at'])) {
            $mapa['created_at'] = 'creado_en';
        }
        if (defined(static::class . '::UPDATED_AT') && static::UPDATED_AT === 'actualizado_en' && !isset($mapa['updated_at'])) {
            $mapa['updated_at'] = 'actualizado_en';
        }

        return $mapa;
    }

    protected function traducirValorABd(string $col, mixed $value): mixed
    {
        if (!is_string($value) && !is_int($value)) {
            return $value;
        }
        $tabla = property_exists($this, 'valoresBd') ? ($this->valoresBd[$col] ?? null) : null;
        return ($tabla && array_key_exists($value, $tabla)) ? $tabla[$value] : $value;
    }

    protected function traducirValorAApi(string $col, mixed $value): mixed
    {
        if (!is_string($value) && !is_int($value)) {
            return $value;
        }
        $tabla = property_exists($this, 'valoresApi') ? ($this->valoresApi[$col] ?? null) : null;
        return ($tabla && array_key_exists($value, $tabla)) ? $tabla[$value] : $value;
    }

    public function fill(array $attributes)
    {
        $mapa = $this->mapaApiCompleto();
        $traducidos = [];

        foreach ($attributes as $k => $v) {
            if (array_key_exists($k, $mapa)) {
                $col = $mapa[$k];
                $traducidos[$col] = $this->traducirValorABd($col, $v);
            } else {
                $traducidos[$k] = $this->traducirValorABd((string) $k, $v);
            }
        }

        return parent::fill($traducidos);
    }

    public function setAttribute($key, $value)
    {
        $mapa = $this->mapaApiCompleto();
        if (array_key_exists($key, $mapa)) {
            $col = $mapa[$key];
            return parent::setAttribute($col, $this->traducirValorABd($col, $value));
        }

        return parent::setAttribute($key, $this->traducirValorABd((string) $key, $value));
    }

    public function getAttribute($key)
    {
        if (!$key) {
            return null;
        }

        if (
            array_key_exists($key, $this->attributes) ||
            array_key_exists($key, $this->casts) ||
            $this->hasGetMutator($key) ||
            $this->hasAttributeGetMutator($key) ||
            $this->isClassCastable($key) ||
            $this->relationLoaded($key)
        ) {
            $val = parent::getAttribute($key);
            return $val;
        }

        $mapa = $this->mapaApiCompleto();
        if (array_key_exists($key, $mapa)) {
            $col = $mapa[$key];
            return $this->traducirValorAApi($col, parent::getAttribute($col));
        }

        return parent::getAttribute($key);
    }

    public function attributesToArray()
    {
        $raw = parent::attributesToArray();
        $mapa = $this->mapaApiCompleto();
        $inverso = array_flip($mapa);
        $salida = [];

        foreach ($raw as $k => $v) {
            if (array_key_exists($k, $inverso)) {
                $apiKey = $inverso[$k];
                $salida[$apiKey] = $this->traducirValorAApi((string) $k, $v);
            } else {
                $salida[$k] = $v;
            }
        }

        return $salida;
    }
}
