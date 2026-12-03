-- La reparación por garantía ya no pide proveedor ni folio
ALTER TABLE reparaciones DROP CONSTRAINT IF EXISTS reparaciones_garantia_check;
