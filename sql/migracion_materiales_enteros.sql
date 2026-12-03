-- SICLO: materiales en enteros y consumibles (latas, frascos, rollos)
-- Ejecutar una sola vez sobre una base existente, después de hacer un respaldo:
--   pg_dump -U postgres -d siclo -f respaldo.sql
--   psql -U postgres -d siclo -f sql/migracion_materiales_enteros.sql

BEGIN;

-- 1. Unidades: solo pieza, envase (lata, frasco), paquete y rollo
ALTER TABLE materiales DROP CONSTRAINT IF EXISTS materiales_unidad_check;
UPDATE materiales SET unidad = 'ENV' WHERE unidad IN ('ML', 'L', 'G', 'KG');
UPDATE materiales SET unidad = 'ROL' WHERE unidad = 'M';
ALTER TABLE materiales ADD CONSTRAINT materiales_unidad_check
    CHECK (unidad IN ('PZA', 'ENV', 'PAQ', 'ROL'));

-- 2. Todas las cantidades en enteros
ALTER TABLE materiales ADD COLUMN IF NOT EXISTS minimo INTEGER NOT NULL DEFAULT 0;
ALTER TABLE materiales DROP CONSTRAINT IF EXISTS materiales_minimo_check;
ALTER TABLE materiales ADD CONSTRAINT materiales_minimo_check CHECK (minimo >= 0);
ALTER TABLE materiales ALTER COLUMN existencia TYPE INTEGER USING ROUND(existencia)::INTEGER;
ALTER TABLE materiales ALTER COLUMN minimo TYPE INTEGER USING ROUND(minimo)::INTEGER;
ALTER TABLE reparacion_materiales ALTER COLUMN cantidad TYPE INTEGER USING GREATEST(1, ROUND(cantidad))::INTEGER;
ALTER TABLE movimientos_materiales ALTER COLUMN cantidad TYPE INTEGER USING GREATEST(1, ROUND(cantidad))::INTEGER;

-- 3. Los insumos que se habían guardado como refacción pasan a consumible
--    (después se puede corregir cualquier material desde "Editar" en el catálogo)
UPDATE materiales SET tipo = 'CONSUMIBLE', unidad = 'PAQ'
 WHERE tipo = 'REFACCION' AND nombre ILIKE '%toalla%';
UPDATE materiales SET tipo = 'CONSUMIBLE', unidad = 'ROL'
 WHERE tipo = 'REFACCION' AND nombre ILIKE '%cinta%';
UPDATE materiales SET tipo = 'CONSUMIBLE', unidad = 'ENV'
 WHERE tipo = 'REFACCION' AND (nombre ILIKE '%alcohol%' OR nombre ILIKE '%aire%' OR nombre ILIKE '%limpiador%');

-- En las reparaciones, un consumible solo se marca como usado (cantidad 1)
UPDATE reparacion_materiales rm SET cantidad = 1
  FROM materiales m
 WHERE m.id = rm.material_id AND m.tipo = 'CONSUMIBLE' AND rm.cantidad <> 1;

COMMIT;
