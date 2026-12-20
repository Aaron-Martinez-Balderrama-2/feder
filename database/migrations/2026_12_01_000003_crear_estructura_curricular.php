<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE categorias (
    id BIGSERIAL PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL UNIQUE,
    slug VARCHAR(90) NOT NULL UNIQUE,
    descripcion VARCHAR(255),
    icono VARCHAR(30) NOT NULL DEFAULT 'spark',
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
COMMENT ON TABLE categorias IS 'Areas tematicas para clasificar los cursos y programas de formacion.';

CREATE TABLE periodos (
    id BIGSERIAL PRIMARY KEY,
    codigo VARCHAR(25) NOT NULL UNIQUE,
    nombre VARCHAR(100) NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CHECK (fecha_fin >= fecha_inicio)
);
COMMENT ON TABLE periodos IS 'Gestiones o periodos academicos de la incubadora (ej. 2026-2).';

CREATE TABLE cursos (
    id BIGSERIAL PRIMARY KEY,
    categoria_id BIGINT REFERENCES categorias(id) ON DELETE SET NULL,
    periodo_id BIGINT REFERENCES periodos(id) ON DELETE SET NULL,
    organizacion_id BIGINT REFERENCES organizaciones(id) ON DELETE SET NULL,
    instructor_id BIGINT REFERENCES usuarios(id) ON DELETE SET NULL,
    titulo VARCHAR(150) NOT NULL,
    slug VARCHAR(160) NOT NULL UNIQUE,
    resumen VARCHAR(255) NOT NULL,
    descripcion TEXT NOT NULL,
    objetivo VARCHAR(255) NOT NULL,
    nivel VARCHAR(20) NOT NULL DEFAULT 'inicial'
        CHECK (nivel IN ('inicial', 'intermedio', 'avanzado')),
    modalidad VARCHAR(20) NOT NULL DEFAULT 'hibrida'
        CHECK (modalidad IN ('presencial', 'virtual', 'hibrida')),
    ubicacion VARCHAR(150),
    cupo_minimo SMALLINT NOT NULL DEFAULT 1 CHECK (cupo_minimo >= 1),
    cupo_maximo SMALLINT NOT NULL DEFAULT 30 CHECK (cupo_maximo >= 1),
    horas SMALLINT NOT NULL DEFAULT 60 CHECK (horas > 0),
    nota_minima NUMERIC(5,2) NOT NULL DEFAULT 51.00
        CHECK (nota_minima >= 0 AND nota_minima <= 100),
    asistencia_min SMALLINT NOT NULL DEFAULT 70
        CHECK (asistencia_min >= 0 AND asistencia_min <= 100),
    requiere_feria BOOLEAN NOT NULL DEFAULT FALSE,
    baja_conectividad BOOLEAN NOT NULL DEFAULT TRUE,
    color CHAR(7) NOT NULL DEFAULT '#F7780F',
    portada VARCHAR(255),
    enlace_meet TEXT,
    enlace_whatsapp TEXT,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'borrador'
        CHECK (estado IN ('borrador', 'publicado', 'archivado')),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CHECK (fecha_fin >= fecha_inicio),
    CHECK (cupo_maximo >= cupo_minimo)
);
CREATE INDEX idx_cursos_estado ON cursos (estado);
CREATE INDEX idx_cursos_categoria_periodo ON cursos (categoria_id, periodo_id);
COMMENT ON TABLE cursos IS 'Programas gratuitos y convocatorias de formacion empresarial de FEDER.';

CREATE TABLE prerrequisitos (
    curso_id BIGINT NOT NULL REFERENCES cursos(id) ON DELETE CASCADE,
    requiere_id BIGINT NOT NULL REFERENCES cursos(id) ON DELETE CASCADE,
    obligatorio BOOLEAN NOT NULL DEFAULT TRUE,
    notas VARCHAR(200),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (curso_id, requiere_id),
    CHECK (curso_id <> requiere_id)
);
COMMENT ON TABLE prerrequisitos IS 'Cursos que deben aprobarse antes de inscribirse en otro curso.';

CREATE TABLE modulos (
    id BIGSERIAL PRIMARY KEY,
    curso_id BIGINT NOT NULL REFERENCES cursos(id) ON DELETE CASCADE,
    previo_id BIGINT REFERENCES modulos(id) ON DELETE SET NULL,
    titulo VARCHAR(150) NOT NULL,
    descripcion TEXT,
    orden SMALLINT NOT NULL CHECK (orden >= 1),
    peso SMALLINT NOT NULL DEFAULT 25 CHECK (peso >= 0 AND peso <= 100),
    completado BOOLEAN NOT NULL DEFAULT FALSE,
    completado_en TIMESTAMPTZ,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (curso_id, orden),
    CHECK (id <> previo_id)
);
COMMENT ON TABLE modulos IS 'Fases curriculares secuenciales de un curso (ej. Modelo de negocio, Finanzas).';

CREATE TABLE clases (
    id BIGSERIAL PRIMARY KEY,
    modulo_id BIGINT NOT NULL REFERENCES modulos(id) ON DELETE CASCADE,
    titulo VARCHAR(150) NOT NULL,
    descripcion TEXT,
    orden SMALLINT NOT NULL DEFAULT 1 CHECK (orden >= 1),
    programada_en TIMESTAMPTZ,
    asistencia_abre TIMESTAMPTZ,
    asistencia_cierra TIMESTAMPTZ,
    codigo_asistencia VARCHAR(20),
    resumen_ligero TEXT,
    completada BOOLEAN NOT NULL DEFAULT FALSE,
    completada_en TIMESTAMPTZ,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (modulo_id, orden)
);
COMMENT ON TABLE clases IS 'Sesiones o subfases dentro de cada modulo con control de avance y asistencia.';

CREATE TABLE materiales (
    id BIGSERIAL PRIMARY KEY,
    modulo_id BIGINT NOT NULL REFERENCES modulos(id) ON DELETE CASCADE,
    clase_id BIGINT REFERENCES clases(id) ON DELETE SET NULL,
    subido_por BIGINT REFERENCES usuarios(id) ON DELETE SET NULL,
    titulo VARCHAR(150) NOT NULL,
    tipo VARCHAR(30) NOT NULL DEFAULT 'documento'
        CHECK (tipo IN ('documento', 'guia_ligera', 'plantilla', 'audio_ligero', 'enlace')),
    ruta_archivo TEXT,
    url_externa TEXT,
    tamano_bytes BIGINT NOT NULL DEFAULT 0 CHECK (tamano_bytes >= 0),
    nivel_peso VARCHAR(20) NOT NULL DEFAULT 'ultra_ligero'
        CHECK (nivel_peso IN ('ultra_ligero', 'estandar', 'pesado')),
    resumen_offline TEXT,
    descargas INTEGER NOT NULL DEFAULT 0 CHECK (descargas >= 0),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX idx_materiales_modulo ON materiales (modulo_id);
COMMENT ON TABLE materiales IS 'Recursos didacticos optimizados para baja conectividad (PDF ligero, guias, enlaces).';
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS materiales CASCADE;
DROP TABLE IF EXISTS clases CASCADE;
DROP TABLE IF EXISTS modulos CASCADE;
DROP TABLE IF EXISTS prerrequisitos CASCADE;
DROP TABLE IF EXISTS cursos CASCADE;
DROP TABLE IF EXISTS periodos CASCADE;
DROP TABLE IF EXISTS categorias CASCADE;
SQL);
    }
};
