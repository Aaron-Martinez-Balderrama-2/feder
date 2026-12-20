<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE visitas (
    id BIGSERIAL PRIMARY KEY,
    ruta VARCHAR(160) NOT NULL UNIQUE,
    titulo VARCHAR(140) NOT NULL DEFAULT 'FEDER',
    total BIGINT NOT NULL DEFAULT 0 CHECK (total >= 0),
    ultima_visita TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
COMMENT ON TABLE visitas IS 'Contador acumulado persistente de visitas por pagina web (footer).';

CREATE TABLE visitas_detalle (
    id BIGSERIAL PRIMARY KEY,
    ruta VARCHAR(160) NOT NULL,
    titulo VARCHAR(140) NOT NULL DEFAULT 'FEDER',
    usuario_id BIGINT REFERENCES usuarios(id) ON DELETE SET NULL,
    ip VARCHAR(45),
    agente VARCHAR(255),
    visitado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX idx_visitas_detalle_ruta_fecha ON visitas_detalle (ruta, visitado_en);
COMMENT ON TABLE visitas_detalle IS 'Registro individual de cada visita web para metricas de trafico.';

CREATE TABLE bitacora (
    id BIGSERIAL PRIMARY KEY,
    usuario_id BIGINT REFERENCES usuarios(id) ON DELETE SET NULL,
    canal VARCHAR(10) NOT NULL DEFAULT 'web' CHECK (canal IN ('web', 'email')),
    correo_origen VARCHAR(150),
    evento VARCHAR(40) NOT NULL,
    recurso VARCHAR(120) NOT NULL,
    detalle TEXT,
    ip VARCHAR(45),
    agente VARCHAR(255),
    metodo_http VARCHAR(10),
    ruta VARCHAR(180),
    codigo_http SMALLINT,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX idx_bitacora_canal_evento_fecha ON bitacora (canal, evento, creado_en);
CREATE INDEX idx_bitacora_ruta ON bitacora (ruta);
COMMENT ON TABLE bitacora IS 'Auditoria unificada de eventos Web (logins, fallos, RBAC) y comandos recibidos por Email.';

CREATE TABLE ajustes (
    clave VARCHAR(80) PRIMARY KEY,
    valor TEXT NOT NULL,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
COMMENT ON TABLE ajustes IS 'Parametros institucionales editables de FEDER y plantilla de certificados.';

-- =========================================================================
-- TRIGGERS PL/pgSQL (Capa 3: integridad concurrente y contadores)
-- =========================================================================

CREATE OR REPLACE FUNCTION fn_contar_visitas()
RETURNS TRIGGER AS $$
BEGIN
    INSERT INTO visitas (ruta, titulo, total, ultima_visita)
    VALUES (NEW.ruta, COALESCE(NEW.titulo, 'FEDER'), 1, COALESCE(NEW.visitado_en, NOW()))
    ON CONFLICT (ruta) DO UPDATE
    SET total = visitas.total + 1,
        titulo = COALESCE(EXCLUDED.titulo, visitas.titulo),
        ultima_visita = COALESCE(NEW.visitado_en, NOW());
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_contar_visitas
AFTER INSERT ON visitas_detalle
FOR EACH ROW EXECUTE FUNCTION fn_contar_visitas();

CREATE OR REPLACE FUNCTION fn_contar_respuestas()
RETURNS TRIGGER AS $$
DECLARE
    v_hilo_id BIGINT;
BEGIN
    v_hilo_id := COALESCE(NEW.hilo_id, OLD.hilo_id);
    UPDATE hilos
    SET total_respuestas = (SELECT COUNT(*) FROM respuestas WHERE hilo_id = v_hilo_id),
        actualizado_en = NOW()
    WHERE id = v_hilo_id;
    RETURN COALESCE(NEW, OLD);
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_contar_respuestas
AFTER INSERT OR DELETE ON respuestas
FOR EACH ROW EXECUTE FUNCTION fn_contar_respuestas();

CREATE OR REPLACE FUNCTION fn_validar_cupo_curso()
RETURNS TRIGGER AS $$
DECLARE
    v_cupo_max SMALLINT;
    v_ocupados INTEGER;
BEGIN
    IF NEW.estado NOT IN ('activa', 'completada') THEN
        RETURN NEW;
    END IF;

    SELECT cupo_maximo INTO v_cupo_max
    FROM cursos
    WHERE id = NEW.curso_id
    FOR UPDATE;

    IF v_cupo_max IS NULL THEN
        RAISE EXCEPTION 'El curso % no existe.', NEW.curso_id;
    END IF;

    SELECT COUNT(*) INTO v_ocupados
    FROM inscripciones
    WHERE curso_id = NEW.curso_id
      AND estado IN ('activa', 'completada')
      AND id IS DISTINCT FROM NEW.id;

    IF v_ocupados >= v_cupo_max THEN
        RAISE EXCEPTION 'Cupo maximo (%) alcanzado para el curso %.', v_cupo_max, NEW.curso_id
            USING ERRCODE = 'check_violation';
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_validar_cupo_curso
BEFORE INSERT OR UPDATE OF estado, curso_id ON inscripciones
FOR EACH ROW EXECUTE FUNCTION fn_validar_cupo_curso();

-- =========================================================================
-- VISTAS SQL (evitan columnas derivadas y mantienen 3FN)
-- =========================================================================

CREATE OR REPLACE VIEW v_progreso_cursos AS
SELECT
    c.id AS curso_id,
    COUNT(cl.id) AS total_clases,
    COUNT(cl.id) FILTER (WHERE cl.completada) AS clases_completadas,
    CASE
        WHEN COUNT(cl.id) = 0 THEN 0
        ELSE ROUND((COUNT(cl.id) FILTER (WHERE cl.completada))::NUMERIC * 100 / COUNT(cl.id))::SMALLINT
    END AS progreso_pct
FROM cursos c
LEFT JOIN modulos m ON m.curso_id = c.id
LEFT JOIN clases cl ON cl.modulo_id = m.id
GROUP BY c.id;

CREATE OR REPLACE VIEW v_tiempo_usuarios AS
SELECT
    u.id AS usuario_id,
    COALESCE(SUM(s.segundos), 0)::BIGINT AS total_segundos
FROM usuarios u
LEFT JOIN sesiones_uso s ON s.usuario_id = u.id
GROUP BY u.id;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP VIEW IF EXISTS v_tiempo_usuarios;
DROP VIEW IF EXISTS v_progreso_cursos;
DROP TRIGGER IF EXISTS trg_validar_cupo_curso ON inscripciones;
DROP FUNCTION IF EXISTS fn_validar_cupo_curso();
DROP TRIGGER IF EXISTS trg_contar_respuestas ON respuestas;
DROP FUNCTION IF EXISTS fn_contar_respuestas();
DROP TRIGGER IF EXISTS trg_contar_visitas ON visitas_detalle;
DROP FUNCTION IF EXISTS fn_contar_visitas();
DROP TABLE IF EXISTS ajustes CASCADE;
DROP TABLE IF EXISTS bitacora CASCADE;
DROP TABLE IF EXISTS visitas_detalle CASCADE;
DROP TABLE IF EXISTS visitas CASCADE;
SQL);
    }
};
