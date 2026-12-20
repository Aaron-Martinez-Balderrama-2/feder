<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE organizaciones (
    id BIGSERIAL PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL UNIQUE,
    tipo VARCHAR(30) NOT NULL DEFAULT 'asociacion'
        CHECK (tipo IN ('asociacion', 'fundacion', 'municipio', 'comunidad', 'independiente')),
    municipio VARCHAR(100) NOT NULL DEFAULT 'Santa Cruz de la Sierra',
    departamento VARCHAR(60) NOT NULL DEFAULT 'Santa Cruz',
    contacto VARCHAR(120),
    telefono VARCHAR(25),
    estado VARCHAR(20) NOT NULL DEFAULT 'activo'
        CHECK (estado IN ('activo', 'en_gestion', 'finalizado')),
    meta_beneficiarios INTEGER NOT NULL DEFAULT 50 CHECK (meta_beneficiarios >= 0),
    notas TEXT,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
COMMENT ON TABLE organizaciones IS 'Instituciones, asociaciones y municipios aliados en convenio con FEDER.';

CREATE TABLE emprendimientos (
    id BIGSERIAL PRIMARY KEY,
    usuario_id BIGINT NOT NULL UNIQUE REFERENCES usuarios(id) ON DELETE CASCADE,
    organizacion_id BIGINT REFERENCES organizaciones(id) ON DELETE SET NULL,
    nombre VARCHAR(150) NOT NULL,
    rubro VARCHAR(60) NOT NULL,
    etapa VARCHAR(25) NOT NULL DEFAULT 'en_marcha'
        CHECK (etapa IN ('idea', 'inicial', 'en_marcha', 'consolidacion')),
    empleados SMALLINT NOT NULL DEFAULT 1 CHECK (empleados >= 0),
    rango_ingreso VARCHAR(60),
    municipio VARCHAR(100),
    grupo_vulnerable VARCHAR(80),
    notas_impacto TEXT,
    verificado_por BIGINT REFERENCES usuarios(id) ON DELETE SET NULL,
    verificado_en TIMESTAMPTZ,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX idx_emprendimientos_organizacion ON emprendimientos (organizacion_id);
COMMENT ON TABLE emprendimientos IS 'Ficha socioeconomica del microemprendimiento de cada participante (relacion 1:1).';
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS emprendimientos CASCADE;
DROP TABLE IF EXISTS organizaciones CASCADE;
SQL);
    }
};
