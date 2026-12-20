<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE inscripciones (
    id BIGSERIAL PRIMARY KEY,
    usuario_id BIGINT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    curso_id BIGINT NOT NULL REFERENCES cursos(id) ON DELETE CASCADE,
    estado VARCHAR(20) NOT NULL DEFAULT 'activa'
        CHECK (estado IN ('activa', 'completada', 'cancelada')),
    inscrito_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    completado_en TIMESTAMPTZ,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (usuario_id, curso_id)
);
CREATE INDEX idx_inscripciones_curso_estado ON inscripciones (curso_id, estado);
COMMENT ON TABLE inscripciones IS 'Matricula de un participante en un curso gratuito de FEDER.';

CREATE TABLE asistencias (
    id BIGSERIAL PRIMARY KEY,
    inscripcion_id BIGINT NOT NULL REFERENCES inscripciones(id) ON DELETE CASCADE,
    clase_id BIGINT NOT NULL REFERENCES clases(id) ON DELETE CASCADE,
    estado VARCHAR(20) NOT NULL DEFAULT 'presente'
        CHECK (estado IN ('presente', 'tardanza', 'justificado', 'ausente')),
    registrado_por BIGINT REFERENCES usuarios(id) ON DELETE SET NULL,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (inscripcion_id, clase_id)
);
COMMENT ON TABLE asistencias IS 'Registro de asistencia de un estudiante inscrito a una clase especifica.';

CREATE TABLE hilos (
    id BIGSERIAL PRIMARY KEY,
    modulo_id BIGINT NOT NULL REFERENCES modulos(id) ON DELETE CASCADE,
    clase_id BIGINT REFERENCES clases(id) ON DELETE SET NULL,
    usuario_id BIGINT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    titulo VARCHAR(160) NOT NULL,
    cuerpo TEXT NOT NULL,
    fijado BOOLEAN NOT NULL DEFAULT FALSE,
    resuelto BOOLEAN NOT NULL DEFAULT FALSE,
    total_respuestas INTEGER NOT NULL DEFAULT 0 CHECK (total_respuestas >= 0),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX idx_hilos_modulo_fijado ON hilos (modulo_id, fijado, creado_en);
COMMENT ON TABLE hilos IS 'Temas o consultas publicadas en el foro del aula virtual.';

CREATE TABLE respuestas (
    id BIGSERIAL PRIMARY KEY,
    hilo_id BIGINT NOT NULL REFERENCES hilos(id) ON DELETE CASCADE,
    usuario_id BIGINT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    cuerpo TEXT NOT NULL,
    es_instructor BOOLEAN NOT NULL DEFAULT FALSE,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX idx_respuestas_hilo ON respuestas (hilo_id);
COMMENT ON TABLE respuestas IS 'Comentarios publicados dentro de un hilo del foro.';

CREATE TABLE sesiones_uso (
    id BIGSERIAL PRIMARY KEY,
    usuario_id BIGINT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    curso_id BIGINT REFERENCES cursos(id) ON DELETE SET NULL,
    fecha DATE NOT NULL,
    segundos INTEGER NOT NULL DEFAULT 0 CHECK (segundos >= 0),
    latidos INTEGER NOT NULL DEFAULT 0 CHECK (latidos >= 0),
    ultima_ruta VARCHAR(160),
    ultimo_latido TIMESTAMPTZ,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT uq_sesiones_uso_dia UNIQUE NULLS NOT DISTINCT (usuario_id, curso_id, fecha)
);
COMMENT ON TABLE sesiones_uso IS 'Tiempo real en segundos que cada usuario dedica a estudiar por dia y curso.';
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS sesiones_uso CASCADE;
DROP TABLE IF EXISTS respuestas CASCADE;
DROP TABLE IF EXISTS hilos CASCADE;
DROP TABLE IF EXISTS asistencias CASCADE;
DROP TABLE IF EXISTS inscripciones CASCADE;
SQL);
    }
};
