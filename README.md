# SICLO

Sistema web para el control de lectores ópticos en centros de trabajo de CFE.

Proyecto de residencias profesionales (Instituto Tecnológico Superior de Misantla) realizado en el
departamento de Tecnologías de la Información y Comunicaciones de la CFE, Teziutlán, Puebla.

SICLO permite llevar el inventario de los lectores ópticos que se usan para la toma de lecturas,
reportar sus fallas, darles seguimiento (recepción, reparación, devolución o baja) y consultar el
historial de cada equipo y los indicadores de operación.

## Perfiles de usuario

| Función | Usuario | Técnico | Administrador |
|---|:---:|:---:|:---:|
| Reportar fallas (con marcas sobre la imagen del lector) y ver su historial de reportes | ✔ | | |
| Consultar el detalle de un reporte y exportar a PDF el formato de recepción y el de entrega | ✔ (los suyos) | ✔ | ✔ |
| Consultar el inventario y el historial de cada equipo | | ✔ | ✔ |
| Dar de alta y editar equipos (centro de trabajo y responsable) | | | ✔ |
| Recibir equipo dañado | | ✔ | ✔ |
| Registrar la reparación (con materiales o por garantía) o marcar el equipo como irreparable | | ✔ | |
| Devolver equipo reparado | | ✔ | ✔ |
| Dar de baja equipos | | | ✔ |
| Crear, editar, desactivar y eliminar usuarios (asignar su rol) | | | ✔ |
| Catálogo de materiales (existencias, mínimos con alerta, entradas y salidas) | | ✔ | ✔ |
| Historial de reparaciones e indicadores de materiales | | ✔ | ✔ |
| Historial general e indicadores generales | | | ✔ |

## Ciclo de vida de un equipo

```
ACTIVO → (reporte de falla) → PENDIENTE RECEPCION → (recepción en TIC) → EN REVISION
EN REVISION → (reparación registrada) → REPARADO → (devolución) → ACTIVO
EN REVISION → (irreparable, propuesta del técnico) → (baja del administrador) → BAJA
```

Cada movimiento queda registrado en el historial del equipo. Un equipo solo se puede devolver
después de registrar su reparación.

## Reglas principales

- Al reportar por primera vez un equipo que no está en el sistema, se da de alta con el centro de trabajo seleccionado.
  Los reportes posteriores no se permiten si el centro seleccionado es distinto al del equipo;
  solo un administrador puede cambiar el centro de un equipo (edición del equipo).
- No se puede reportar un equipo que ya tiene un reporte activo.
- La fecha de la falla puede ser anterior a hoy, pero no posterior.
- El número de serie y el de etiqueta se guardan en mayúsculas; el número de ticket solo acepta números y es opcional.
- Quien recibe el equipo en TIC es el usuario que tiene la sesión iniciada.
- El número de etiqueta (inventario) es único: dos equipos no pueden tener la misma etiqueta.
- Cada equipo conserva su historial de asignaciones (centro de trabajo y responsable, con fecha de inicio y fin); se actualiza al dar de alta o editar el equipo.
- Cada material puede tener una existencia mínima; si la existencia llega al mínimo o baja de él, se muestra una alerta en el catálogo, en el panel y en los indicadores de materiales.
- Los formatos de recepción y de entrega se generan desde el detalle del reporte con los datos disponibles
  en ese momento (se completan al recibir el equipo y al entregarlo). El botón "Descargar ... (PDF)" guarda el archivo
  directo en la carpeta de Descargas (tamaño carta), sin abrir la ventana de impresión. Se usa
  [html2pdf.js](https://github.com/eKoopmans/html2pdf.js) incluida en `js/`, por lo que no requiere internet.
- Todas las cantidades de materiales son enteras. Unidades: pieza, envase (lata, frasco), paquete y rollo.
- Los materiales son de dos tipos y el catálogo los muestra por separado:
  - **Refacción** (cable, conector): se registra la cantidad en la reparación y se descuenta de la existencia.
  - **Consumible** (alcohol, aire comprimido, cinta, toallas): en la reparación solo se marca como usado; cuando se
    acaba una lata, frasco o rollo, el técnico o el administrador pulsa "Se terminó 1" en el catálogo y la existencia
    baja en 1. Con eso el catálogo calcula cuántas reparaciones rinde cada envase.
  - El tipo, la unidad y el mínimo de cada material se pueden corregir desde "Editar" en el catálogo.
  - Un material se puede eliminar solo si nunca se usó en una reparación; si ya se usó, se desactiva para conservar el historial.
- Fechas y horas del sistema en UTC-6 (`config/base_datos.php`).

## Requisitos

- PHP 8.1 o posterior con las extensiones `pdo_pgsql` y `mbstring`.
- PostgreSQL 14 o posterior y la herramienta `psql`.

## Instalación local

1. Copia `.env.example` como `.env` y escribe los datos de conexión (variables `SICLO_DB_*`).
2. Crea la base de datos: `psql -U postgres -d postgres -f sql/crear_base_datos.sql`
3. Crea las tablas: `psql -U postgres -d siclo -f sql/esquema.sql`
4. Carga los centros de trabajo: `psql -U postgres -d siclo -f sql/datos_iniciales.sql`
5. Crea el primer administrador desde la terminal:
   `php crear_admin.php RPE "NOMBRE COMPLETO" CONTRASEÑA` (contraseña de al menos 8 caracteres).
   Los demás usuarios se crean desde el sistema (panel de administrador, "Usuarios").
6. Inicia el servidor desde la carpeta del proyecto: `php -S localhost:8000`.
   Para comprobar la conexión: `http://localhost:8000/prueba_conexion.php`.

Para actualizar una base de datos creada con una versión anterior, haz un respaldo
(`pg_dump -U postgres -d siclo -f respaldo.sql`) y ejecuta una sola vez `sql/migracion_actualizacion.sql`
y después `sql/migracion_materiales_enteros.sql` (cantidades en enteros y alcohol, aire, cinta y toallas como consumibles).

## Estructura del proyecto

```
config/         Conexión a PostgreSQL, carga del .env y zona horaria
includes/       Encabezado, pie, estados, unidades, carga de reportes y estilos de los formatos
lectores/       Inventario, alta, edición, recepción, devolución y baja
reportes/       Reporte de falla, historial del usuario, detalle del reporte y formatos de recepción y entrega
reparaciones/   Reparaciones, catálogo de materiales, historial e indicadores
historial/      Historial general y por equipo
usuarios/       Gestión de usuarios (alta, edición, activación y baja)
img/            Imágenes de los conectores (USB y DB17)
sql/            crear_base_datos.sql, esquema.sql, datos_iniciales.sql y migracion_actualizacion.sql
```

## Seguridad y respaldos

- No subir al repositorio `.env`, respaldos de la base ni scripts con datos de usuarios.
- Las contraseñas se guardan cifradas con `password_hash`.

## Trabajo futuro

- Importación masiva del inventario desde una hoja de cálculo.
- Despliegue en un servidor institucional.
