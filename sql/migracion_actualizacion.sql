-- Actualiza una base de datos existente al esquema completo de esquema.sql.
-- Uso único, solo para bases creadas con versiones anteriores del sistema.
--   psql -U postgres -d siclo -f sql/migracion_actualizacion.sql
-- Se puede ejecutar más de una vez. Hacer un respaldo antes: pg_dump -U postgres siclo > respaldo.sql

BEGIN;
SET LOCAL TIME ZONE 'Etc/GMT+6';

-- Usuarios
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS nombre VARCHAR(150);
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS activo BOOLEAN NOT NULL DEFAULT TRUE;
ALTER TABLE usuarios DROP COLUMN IF EXISTS centro_trabajo_id;
ALTER TABLE usuarios DROP CONSTRAINT IF EXISTS usuarios_rol_check;
ALTER TABLE usuarios ADD CONSTRAINT usuarios_rol_check
    CHECK (rol IN ('USUARIO', 'TECNICO', 'ADMINISTRADOR'));

-- Lectores
ALTER TABLE lectores ADD COLUMN IF NOT EXISTS estado VARCHAR(30) NOT NULL DEFAULT 'ACTIVO';
ALTER TABLE lectores ALTER COLUMN rpe_asociado DROP NOT NULL;
ALTER TABLE lectores ALTER COLUMN numero_etiqueta DROP NOT NULL;
ALTER TABLE lectores ALTER COLUMN marca DROP NOT NULL;

UPDATE lectores SET estado = REPLACE(estado, '_', ' ') WHERE estado LIKE '%\_%';
UPDATE lectores SET estado = 'EN REVISION' WHERE estado = 'EN GARANTIA';
UPDATE lectores
   SET numero_serie = UPPER(numero_serie), numero_etiqueta = UPPER(numero_etiqueta)
 WHERE numero_serie IS DISTINCT FROM UPPER(numero_serie)
    OR numero_etiqueta IS DISTINCT FROM UPPER(numero_etiqueta);

ALTER TABLE lectores DROP CONSTRAINT IF EXISTS lectores_estado_check;
ALTER TABLE lectores ADD CONSTRAINT lectores_estado_check
    CHECK (estado IN ('ACTIVO', 'PENDIENTE RECEPCION', 'EN REVISION', 'REPARADO', 'BAJA'));

UPDATE lectores SET numero_etiqueta = NULL WHERE numero_etiqueta IN ('', 'N/A', 'S/N');

DROP INDEX IF EXISTS idx_lectores_numero_serie;
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid = 'lectores'::regclass AND contype = 'u'
                   AND pg_get_constraintdef(oid) = 'UNIQUE (numero_serie)') THEN
        ALTER TABLE lectores ADD CONSTRAINT lectores_numero_serie_key UNIQUE (numero_serie);
    END IF;
END $$;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid = 'lectores'::regclass AND contype = 'u'
                   AND pg_get_constraintdef(oid) = 'UNIQUE (numero_etiqueta)') THEN
        ALTER TABLE lectores ADD CONSTRAINT lectores_numero_etiqueta_key UNIQUE (numero_etiqueta);
    END IF;
END $$;

-- Reportes de falla
ALTER TABLE reportes_falla ADD COLUMN IF NOT EXISTS observaciones TEXT;
ALTER TABLE reportes_falla ADD COLUMN IF NOT EXISTS recepcion_fecha TIMESTAMPTZ;
ALTER TABLE reportes_falla ADD COLUMN IF NOT EXISTS recepcion_rpe_entrega VARCHAR(30);
ALTER TABLE reportes_falla ADD COLUMN IF NOT EXISTS recepcion_usuario_id BIGINT REFERENCES usuarios(id);
ALTER TABLE reportes_falla ADD COLUMN IF NOT EXISTS devolucion_fecha TIMESTAMPTZ;
ALTER TABLE reportes_falla ADD COLUMN IF NOT EXISTS devolucion_rpe_recibe VARCHAR(30);
ALTER TABLE reportes_falla ADD COLUMN IF NOT EXISTS devolucion_usuario_id BIGINT REFERENCES usuarios(id);
ALTER TABLE reportes_falla ADD COLUMN IF NOT EXISTS devolucion_detalles TEXT;
ALTER TABLE reportes_falla ADD COLUMN IF NOT EXISTS fecha_falla DATE;
UPDATE reportes_falla SET fecha_falla = creado_en::date WHERE fecha_falla IS NULL;
ALTER TABLE reportes_falla ALTER COLUMN fecha_falla SET DEFAULT CURRENT_DATE;
ALTER TABLE reportes_falla ALTER COLUMN fecha_falla SET NOT NULL;
ALTER TABLE reportes_falla ALTER COLUMN numero_ticket DROP NOT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid = 'reportes_falla'::regclass AND contype = 'u'
                   AND pg_get_constraintdef(oid) = 'UNIQUE (folio)') THEN
        ALTER TABLE reportes_falla ADD CONSTRAINT reportes_falla_folio_key UNIQUE (folio);
    END IF;
END $$;

-- Marcas de daño (una fila por marca); las marcas únicas anteriores se copian antes de quitar las columnas
CREATE TABLE IF NOT EXISTS reporte_marcas (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    reporte_id BIGINT NOT NULL REFERENCES reportes_falla(id) ON DELETE CASCADE,
    coordenada_x NUMERIC(5,2) NOT NULL CHECK (coordenada_x BETWEEN 0 AND 100),
    coordenada_y NUMERIC(5,2) NOT NULL CHECK (coordenada_y BETWEEN 0 AND 100),
    orden SMALLINT NOT NULL DEFAULT 1
);

DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.columns
                WHERE table_name = 'reportes_falla' AND column_name = 'coordenada_x') THEN
        INSERT INTO reporte_marcas (reporte_id, coordenada_x, coordenada_y, orden)
        SELECT r.id, r.coordenada_x, r.coordenada_y, 1
          FROM reportes_falla r
         WHERE r.coordenada_x BETWEEN 0 AND 100
           AND r.coordenada_y BETWEEN 0 AND 100
           AND NOT EXISTS (SELECT 1 FROM reporte_marcas m WHERE m.reporte_id = r.id);
        ALTER TABLE reportes_falla DROP COLUMN coordenada_x, DROP COLUMN coordenada_y;
    END IF;
END $$;

-- Historial: acciones con guion bajo (REPORTE_FALLA, RECEPCION_EQUIPO, ...)
UPDATE historial SET accion = REPLACE(accion, ' ', '_') WHERE accion LIKE '% %';

-- Materiales y reparaciones
CREATE TABLE IF NOT EXISTS materiales (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    descripcion TEXT,
    unidad VARCHAR(5) NOT NULL DEFAULT 'PZA',
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
ALTER TABLE materiales ADD COLUMN IF NOT EXISTS unidad VARCHAR(5) NOT NULL DEFAULT 'PZA';
ALTER TABLE materiales ADD COLUMN IF NOT EXISTS tipo VARCHAR(12) NOT NULL DEFAULT 'REFACCION';
ALTER TABLE materiales ADD COLUMN IF NOT EXISTS existencia INTEGER NOT NULL DEFAULT 0;
ALTER TABLE materiales ADD COLUMN IF NOT EXISTS minimo INTEGER NOT NULL DEFAULT 0;
ALTER TABLE materiales DROP CONSTRAINT IF EXISTS materiales_unidad_check;
UPDATE materiales SET unidad = 'ENV' WHERE unidad IN ('ML', 'L', 'G', 'KG');
UPDATE materiales SET unidad = 'ROL' WHERE unidad = 'M';
ALTER TABLE materiales ADD CONSTRAINT materiales_unidad_check
    CHECK (unidad IN ('PZA', 'ENV', 'PAQ', 'ROL'));
-- Todas las cantidades se manejan en enteros
ALTER TABLE materiales ALTER COLUMN existencia TYPE INTEGER USING ROUND(existencia)::INTEGER;
ALTER TABLE materiales ALTER COLUMN minimo TYPE INTEGER USING ROUND(minimo)::INTEGER;
ALTER TABLE materiales DROP CONSTRAINT IF EXISTS materiales_tipo_check;
ALTER TABLE materiales ADD CONSTRAINT materiales_tipo_check CHECK (tipo IN ('REFACCION', 'CONSUMIBLE'));
ALTER TABLE materiales DROP CONSTRAINT IF EXISTS materiales_minimo_check;
ALTER TABLE materiales ADD CONSTRAINT materiales_minimo_check CHECK (minimo >= 0);
ALTER TABLE materiales DROP CONSTRAINT IF EXISTS materiales_existencia_check;
ALTER TABLE materiales ADD CONSTRAINT materiales_existencia_check CHECK (existencia >= 0);

CREATE TABLE IF NOT EXISTS movimientos_materiales (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    material_id BIGINT NOT NULL REFERENCES materiales(id),
    tipo VARCHAR(10) NOT NULL CHECK (tipo IN ('ENTRADA', 'SALIDA')),
    cantidad INTEGER NOT NULL CHECK (cantidad > 0),
    nota TEXT,
    usuario_id BIGINT NOT NULL REFERENCES usuarios(id),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS reparaciones (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    lector_id BIGINT NOT NULL REFERENCES lectores(id),
    tecnico_id BIGINT NOT NULL REFERENCES usuarios(id),
    resultado VARCHAR(20) NOT NULL,
    diagnostico TEXT NOT NULL,
    trabajo_realizado TEXT,
    proveedor VARCHAR(150),
    folio_garantia VARCHAR(100),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
ALTER TABLE reparaciones ADD COLUMN IF NOT EXISTS reporte_id BIGINT REFERENCES reportes_falla(id);
ALTER TABLE reparaciones ADD COLUMN IF NOT EXISTS proveedor VARCHAR(150);
ALTER TABLE reparaciones ADD COLUMN IF NOT EXISTS folio_garantia VARCHAR(100);
ALTER TABLE reparaciones DROP COLUMN IF EXISTS fecha_envio_garantia;
ALTER TABLE reparaciones DROP COLUMN IF EXISTS fecha_regreso_garantia;
ALTER TABLE reparaciones DROP COLUMN IF EXISTS observaciones_garantia;

ALTER TABLE reparaciones DROP CONSTRAINT IF EXISTS reparaciones_resultado_check;
ALTER TABLE reparaciones ADD CONSTRAINT reparaciones_resultado_check
    CHECK (resultado IN ('REPARADO', 'GARANTIA', 'IRREPARABLE'));
ALTER TABLE reparaciones DROP CONSTRAINT IF EXISTS reparaciones_garantia_check;
ALTER TABLE reparaciones ADD CONSTRAINT reparaciones_garantia_check
    CHECK (resultado <> 'GARANTIA' OR proveedor IS NOT NULL);

CREATE TABLE IF NOT EXISTS reparacion_materiales (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    reparacion_id BIGINT NOT NULL REFERENCES reparaciones(id) ON DELETE CASCADE,
    material_id BIGINT NOT NULL REFERENCES materiales(id),
    cantidad INTEGER NOT NULL CHECK (cantidad > 0),
    UNIQUE (reparacion_id, material_id)
);
ALTER TABLE reparacion_materiales ALTER COLUMN cantidad TYPE INTEGER USING GREATEST(1, ROUND(cantidad))::INTEGER;
ALTER TABLE movimientos_materiales ALTER COLUMN cantidad TYPE INTEGER USING GREATEST(1, ROUND(cantidad))::INTEGER;

-- Historial de asignaciones de cada equipo (centro y responsable); se toma como punto de partida la asignación actual
CREATE TABLE IF NOT EXISTS asignaciones (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    lector_id BIGINT NOT NULL REFERENCES lectores(id),
    centro_trabajo_id BIGINT NOT NULL REFERENCES centros_trabajo(id),
    rpe_asociado VARCHAR(30),
    desde TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    hasta TIMESTAMPTZ,
    usuario_id BIGINT REFERENCES usuarios(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_asignaciones_vigente ON asignaciones(lector_id) WHERE hasta IS NULL;
CREATE INDEX IF NOT EXISTS idx_asignaciones_lector ON asignaciones(lector_id);

INSERT INTO asignaciones (lector_id, centro_trabajo_id, rpe_asociado, desde)
SELECT l.id, l.centro_trabajo_id, l.rpe_asociado, l.creado_en
  FROM lectores l
 WHERE NOT EXISTS (SELECT 1 FROM asignaciones a WHERE a.lector_id = l.id);

-- Índices
CREATE UNIQUE INDEX IF NOT EXISTS ux_materiales_nombre ON materiales (LOWER(nombre));
CREATE INDEX IF NOT EXISTS idx_lectores_estado ON lectores(estado);
CREATE INDEX IF NOT EXISTS idx_reportes_falla_fecha ON reportes_falla(fecha_falla);
CREATE INDEX IF NOT EXISTS idx_reporte_marcas_reporte ON reporte_marcas(reporte_id);
CREATE INDEX IF NOT EXISTS idx_historial_accion ON historial(accion);
CREATE INDEX IF NOT EXISTS idx_reparaciones_lector ON reparaciones(lector_id);
CREATE INDEX IF NOT EXISTS idx_reparaciones_reporte ON reparaciones(reporte_id);
CREATE INDEX IF NOT EXISTS idx_movimientos_material ON movimientos_materiales(material_id);
CREATE INDEX IF NOT EXISTS idx_reparaciones_creado ON reparaciones(creado_en);
CREATE INDEX IF NOT EXISTS idx_reparacion_materiales_material ON reparacion_materiales(material_id);

COMMIT;
