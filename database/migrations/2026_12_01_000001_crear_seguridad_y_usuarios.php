<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE roles (
    id BIGSERIAL PRIMARY KEY,
    clave VARCHAR(30) NOT NULL UNIQUE,
    nombre VARCHAR(60) NOT NULL,
    descripcion VARCHAR(200),
    es_sistema BOOLEAN NOT NULL DEFAULT FALSE,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
COMMENT ON TABLE roles IS 'Perfiles de acceso RBAC del sistema (admin, director, instructor, participante).';

CREATE TABLE permisos (
    id BIGSERIAL PRIMARY KEY,
    clave VARCHAR(60) NOT NULL UNIQUE,
    nombre VARCHAR(100) NOT NULL,
    modulo VARCHAR(40) NOT NULL,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
COMMENT ON TABLE permisos IS 'Acciones puntuales autorizadas para los roles en la matriz de acceso.';

CREATE TABLE rol_permiso (
    rol_id BIGINT NOT NULL REFERENCES roles(id) ON DELETE CASCADE,
    permiso_id BIGINT NOT NULL REFERENCES permisos(id) ON DELETE CASCADE,
    PRIMARY KEY (rol_id, permiso_id)
);
COMMENT ON TABLE rol_permiso IS 'Tabla intermedia N:M que asigna permisos a cada rol.';

CREATE TABLE menus (
    id BIGSERIAL PRIMARY KEY,
    permiso_id BIGINT REFERENCES permisos(id) ON DELETE SET NULL,
    etiqueta VARCHAR(60) NOT NULL,
    ruta VARCHAR(120) NOT NULL,
    icono VARCHAR(30) NOT NULL DEFAULT 'spark',
    seccion VARCHAR(20) NOT NULL DEFAULT 'espacio'
        CHECK (seccion IN ('principal', 'espacio', 'gestion')),
    orden SMALLINT NOT NULL DEFAULT 10 CHECK (orden >= 0),
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX idx_menus_seccion_activo_orden ON menus (seccion, activo, orden);
COMMENT ON TABLE menus IS 'Opciones del menu de navegacion dinamico renderizado segun permisos del rol.';

CREATE TABLE usuarios (
    id BIGSERIAL PRIMARY KEY,
    rol_id BIGINT NOT NULL REFERENCES roles(id) ON DELETE RESTRICT,
    ci VARCHAR(20) UNIQUE,
    nombres VARCHAR(80) NOT NULL,
    apellidos VARCHAR(80) NOT NULL DEFAULT '',
    correo VARCHAR(150) NOT NULL UNIQUE,
    clave_hash VARCHAR(255) NOT NULL,
    telefono VARCHAR(25),
    direccion VARCHAR(200),
    ciudad VARCHAR(80),
    fecha_nacimiento DATE,
    genero VARCHAR(20) CHECK (genero IS NULL OR genero IN ('masculino', 'femenino', 'otro')),
    nivel_educativo VARCHAR(60),
    foto VARCHAR(255),
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    ultimo_acceso TIMESTAMPTZ,
    correo_verificado_en TIMESTAMPTZ,
    token_recordar VARCHAR(100),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX idx_usuarios_rol_activo ON usuarios (rol_id, activo);
COMMENT ON TABLE usuarios IS 'Cuentas y datos personales compartidos por la plataforma Web y el sistema de Correo.';

CREATE TABLE preferencias (
    usuario_id BIGINT PRIMARY KEY REFERENCES usuarios(id) ON DELETE CASCADE,
    tema VARCHAR(20) NOT NULL DEFAULT 'adultos'
        CHECK (tema IN ('ninos', 'jovenes', 'adultos', 'adulto_mayor', 'ejecutivo', 'lectura')),
    modo_color VARCHAR(15) NOT NULL DEFAULT 'auto'
        CHECK (modo_color IN ('auto', 'claro', 'oscuro')),
    escala_fuente NUMERIC(3,2) NOT NULL DEFAULT 1.00
        CHECK (escala_fuente >= 0.75 AND escala_fuente <= 1.50),
    alto_contraste BOOLEAN NOT NULL DEFAULT FALSE,
    avatar VARCHAR(40) NOT NULL DEFAULT 'aurora',
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
COMMENT ON TABLE preferencias IS 'Configuracion visual y de accesibilidad por usuario (relacion 1:1).';

CREATE TABLE tokens (
    id BIGSERIAL PRIMARY KEY,
    usuario_id BIGINT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    nombre VARCHAR(60) NOT NULL DEFAULT 'web',
    token_hash CHAR(64) NOT NULL UNIQUE,
    ip VARCHAR(45),
    agente VARCHAR(255),
    ultimo_uso TIMESTAMPTZ,
    expira_en TIMESTAMPTZ,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX idx_tokens_usuario_expira ON tokens (usuario_id, expira_en);
COMMENT ON TABLE tokens IS 'Tokens SHA-256 de sesion API REST para autenticacion del cliente React.';

CREATE TABLE recuperaciones (
    correo VARCHAR(150) PRIMARY KEY,
    token VARCHAR(255) NOT NULL,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
COMMENT ON TABLE recuperaciones IS 'Codigos temporales cifrados para restablecimiento de contrasena.';
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS recuperaciones CASCADE;
DROP TABLE IF EXISTS tokens CASCADE;
DROP TABLE IF EXISTS preferencias CASCADE;
DROP TABLE IF EXISTS usuarios CASCADE;
DROP TABLE IF EXISTS menus CASCADE;
DROP TABLE IF EXISTS rol_permiso CASCADE;
DROP TABLE IF EXISTS permisos CASCADE;
DROP TABLE IF EXISTS roles CASCADE;
SQL);
    }
};
