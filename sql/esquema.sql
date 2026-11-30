-- Esquema completo de SICLO (PostgreSQL 14 o posterior).
-- Ejecutar dentro de la base de datos siclo.

CREATE TABLE usuarios (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    rpe VARCHAR(30) NOT NULL UNIQUE,
    nombre VARCHAR(150),
    contrasena_hash VARCHAR(255) NOT NULL,
    rol VARCHAR(20) NOT NULL CHECK (rol IN ('USUARIO', 'TECNICO', 'ADMINISTRADOR')),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE centros_trabajo (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL UNIQUE,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE lectores (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    numero_serie VARCHAR(100) NOT NULL UNIQUE,
    foto_url TEXT,
    centro_trabajo_id BIGINT NOT NULL REFERENCES centros_trabajo(id),
    rpe_asociado VARCHAR(30),
    tipo_conector VARCHAR(10) NOT NULL CHECK (tipo_conector IN ('USB', 'DB17')),
    numero_etiqueta VARCHAR(100),
    marca VARCHAR(100),
    estado VARCHAR(30) NOT NULL DEFAULT 'ACTIVO'
        CONSTRAINT lectores_estado_check
        CHECK (estado IN ('ACTIVO', 'PENDIENTE RECEPCION', 'EN REVISION', 'REPARADO', 'BAJA')),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE reportes_falla (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    folio VARCHAR(100) NOT NULL UNIQUE,
    numero_ticket VARCHAR(100),
    falla TEXT NOT NULL,
    observaciones TEXT,
    fecha_falla DATE NOT NULL DEFAULT CURRENT_DATE,
    centro_trabajo_id BIGINT NOT NULL REFERENCES centros_trabajo(id),
    lector_id BIGINT NOT NULL REFERENCES lectores(id),
    usuario_id BIGINT NOT NULL REFERENCES usuarios(id),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE reporte_marcas (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    reporte_id BIGINT NOT NULL REFERENCES reportes_falla(id) ON DELETE CASCADE,
    coordenada_x NUMERIC(5,2) NOT NULL CHECK (coordenada_x BETWEEN 0 AND 100),
    coordenada_y NUMERIC(5,2) NOT NULL CHECK (coordenada_y BETWEEN 0 AND 100),
    orden SMALLINT NOT NULL DEFAULT 1
);

CREATE TABLE historial (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    lector_id BIGINT NOT NULL REFERENCES lectores(id),
    accion VARCHAR(100) NOT NULL,
    descripcion TEXT NOT NULL,
    usuario_id BIGINT NOT NULL REFERENCES usuarios(id),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE materiales (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    descripcion TEXT,
    unidad VARCHAR(5) NOT NULL DEFAULT 'PZA'
        CONSTRAINT materiales_unidad_check
        CHECK (unidad IN ('PZA', 'ML', 'L', 'G', 'KG', 'M')),
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE reparaciones (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    lector_id BIGINT NOT NULL REFERENCES lectores(id),
    tecnico_id BIGINT NOT NULL REFERENCES usuarios(id),
    resultado VARCHAR(20) NOT NULL
        CONSTRAINT reparaciones_resultado_check
        CHECK (resultado IN ('REPARADO', 'GARANTIA', 'IRREPARABLE')),
    diagnostico TEXT NOT NULL,
    trabajo_realizado TEXT,
    proveedor VARCHAR(150),
    folio_garantia VARCHAR(100),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT reparaciones_garantia_check CHECK (resultado <> 'GARANTIA' OR proveedor IS NOT NULL)
);

CREATE TABLE reparacion_materiales (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    reparacion_id BIGINT NOT NULL REFERENCES reparaciones(id) ON DELETE CASCADE,
    material_id BIGINT NOT NULL REFERENCES materiales(id),
    cantidad NUMERIC(10,2) NOT NULL CHECK (cantidad > 0),
    UNIQUE (reparacion_id, material_id)
);

CREATE UNIQUE INDEX ux_materiales_nombre ON materiales (LOWER(nombre));
CREATE INDEX idx_lectores_centro ON lectores(centro_trabajo_id);
CREATE INDEX idx_lectores_estado ON lectores(estado);
CREATE INDEX idx_reportes_falla_centro ON reportes_falla(centro_trabajo_id);
CREATE INDEX idx_reportes_falla_lector ON reportes_falla(lector_id);
CREATE INDEX idx_reportes_falla_usuario ON reportes_falla(usuario_id);
CREATE INDEX idx_reportes_falla_fecha ON reportes_falla(fecha_falla);
CREATE INDEX idx_reporte_marcas_reporte ON reporte_marcas(reporte_id);
CREATE INDEX idx_historial_lector ON historial(lector_id);
CREATE INDEX idx_historial_usuario ON historial(usuario_id);
CREATE INDEX idx_historial_accion ON historial(accion);
CREATE INDEX idx_reparaciones_lector ON reparaciones(lector_id);
CREATE INDEX idx_reparaciones_creado ON reparaciones(creado_en);
CREATE INDEX idx_reparacion_materiales_material ON reparacion_materiales(material_id);
