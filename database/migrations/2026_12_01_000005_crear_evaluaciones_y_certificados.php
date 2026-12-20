<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE evaluaciones (
    id BIGSERIAL PRIMARY KEY,
    modulo_id BIGINT NOT NULL REFERENCES modulos(id) ON DELETE CASCADE,
    titulo VARCHAR(150) NOT NULL,
    instrucciones TEXT,
    nota_minima NUMERIC(5,2) NOT NULL DEFAULT 51.00
        CHECK (nota_minima >= 0 AND nota_minima <= 100),
    max_intentos SMALLINT NOT NULL DEFAULT 3 CHECK (max_intentos >= 1),
    publicada BOOLEAN NOT NULL DEFAULT TRUE,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX idx_evaluaciones_modulo ON evaluaciones (modulo_id);
COMMENT ON TABLE evaluaciones IS 'Examenes o cuestionarios asociados a un modulo curricular.';

CREATE TABLE preguntas (
    id BIGSERIAL PRIMARY KEY,
    evaluacion_id BIGINT NOT NULL REFERENCES evaluaciones(id) ON DELETE CASCADE,
    enunciado TEXT NOT NULL,
    tipo VARCHAR(25) NOT NULL DEFAULT 'opcion_multiple'
        CHECK (tipo IN ('opcion_multiple', 'verdadero_falso')),
    puntos NUMERIC(5,2) NOT NULL DEFAULT 25.00 CHECK (puntos > 0),
    explicacion TEXT,
    orden SMALLINT NOT NULL DEFAULT 1 CHECK (orden >= 1),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (evaluacion_id, orden)
);
COMMENT ON TABLE preguntas IS 'Enunciados y puntaje de cada pregunta dentro de una evaluacion.';

CREATE TABLE opciones (
    id BIGSERIAL PRIMARY KEY,
    pregunta_id BIGINT NOT NULL REFERENCES preguntas(id) ON DELETE CASCADE,
    clave VARCHAR(10) NOT NULL,
    texto VARCHAR(255) NOT NULL,
    es_correcta BOOLEAN NOT NULL DEFAULT FALSE,
    orden SMALLINT NOT NULL DEFAULT 1 CHECK (orden >= 1),
    UNIQUE (pregunta_id, clave)
);
COMMENT ON TABLE opciones IS 'Opciones de respuesta de cada pregunta (normalizacion 1FN sin JSON).';

CREATE TABLE intentos (
    id BIGSERIAL PRIMARY KEY,
    evaluacion_id BIGINT NOT NULL REFERENCES evaluaciones(id) ON DELETE CASCADE,
    inscripcion_id BIGINT NOT NULL REFERENCES inscripciones(id) ON DELETE CASCADE,
    puntaje NUMERIC(6,2) NOT NULL DEFAULT 0 CHECK (puntaje >= 0),
    puntaje_max NUMERIC(6,2) NOT NULL DEFAULT 100 CHECK (puntaje_max > 0),
    aprobado BOOLEAN NOT NULL DEFAULT FALSE,
    enviado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX idx_intentos_eval_inscripcion ON intentos (evaluacion_id, inscripcion_id);
COMMENT ON TABLE intentos IS 'Calificaciones e intentos rendidos por un inscrito (via Web o Correo).';

CREATE TABLE respuestas_intento (
    intento_id BIGINT NOT NULL REFERENCES intentos(id) ON DELETE CASCADE,
    pregunta_id BIGINT NOT NULL REFERENCES preguntas(id) ON DELETE CASCADE,
    opcion_id BIGINT REFERENCES opciones(id) ON DELETE SET NULL,
    PRIMARY KEY (intento_id, pregunta_id)
);
COMMENT ON TABLE respuestas_intento IS 'Opcion elegida por el estudiante en cada pregunta de un intento (1FN).';

CREATE TABLE ferias (
    id BIGSERIAL PRIMARY KEY,
    inscripcion_id BIGINT NOT NULL UNIQUE REFERENCES inscripciones(id) ON DELETE CASCADE,
    proyecto VARCHAR(160) NOT NULL,
    stand VARCHAR(30),
    fecha DATE,
    lugar VARCHAR(150),
    puntaje NUMERIC(5,2) NOT NULL DEFAULT 0 CHECK (puntaje >= 0 AND puntaje <= 100),
    estado VARCHAR(20) NOT NULL DEFAULT 'registrado'
        CHECK (estado IN ('registrado', 'participo', 'destacado', 'pendiente')),
    observaciones TEXT,
    evaluado_por BIGINT REFERENCES usuarios(id) ON DELETE SET NULL,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
COMMENT ON TABLE ferias IS 'Participacion y evaluacion de un inscrito en la Feria Productiva Empresarial.';

CREATE TABLE certificados (
    id BIGSERIAL PRIMARY KEY,
    inscripcion_id BIGINT NOT NULL UNIQUE REFERENCES inscripciones(id) ON DELETE CASCADE,
    codigo_qr VARCHAR(60) NOT NULL UNIQUE,
    emitido_por BIGINT REFERENCES usuarios(id) ON DELETE SET NULL,
    nota_final NUMERIC(5,2) CHECK (nota_final IS NULL OR (nota_final >= 0 AND nota_final <= 100)),
    asistencia_pct SMALLINT CHECK (asistencia_pct IS NULL OR (asistencia_pct >= 0 AND asistencia_pct <= 100)),
    horas SMALLINT NOT NULL DEFAULT 60 CHECK (horas > 0),
    archivo TEXT,
    estado VARCHAR(20) NOT NULL DEFAULT 'valido'
        CHECK (estado IN ('valido', 'revocado')),
    emitido_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
COMMENT ON TABLE certificados IS 'Certificados digitales verificables por codigo QR emitidos al aprobar un curso.';
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS certificados CASCADE;
DROP TABLE IF EXISTS ferias CASCADE;
DROP TABLE IF EXISTS respuestas_intento CASCADE;
DROP TABLE IF EXISTS intentos CASCADE;
DROP TABLE IF EXISTS opciones CASCADE;
DROP TABLE IF EXISTS preguntas CASCADE;
DROP TABLE IF EXISTS evaluaciones CASCADE;
SQL);
    }
};
