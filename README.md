# SICLO

Sistema web para el control de lectores ópticos en centros de trabajo de CFE.

Proyecto de residencias profesionales.

SICLO permite llevar el inventario de los lectores ópticos que se usan para la toma de lecturas,
reportar sus fallas, darles seguimiento y consultar el
historial de cada equipo y los indicadores de operación.

## Perfiles de usuario

| Función | Usuario | Técnico | Administrador |
|---|:---:|:---:|:---:|
| Reportar fallas y ver su historial de reportes | ✔ | | |
| Consultar el detalle de un reporte y exportar a PDF el formato de recepción y el de entrega | ✔ | ✔ | ✔ |
| Consultar el inventario y el historial de cada equipo | | ✔ | ✔ |
| Dar de alta y editar equipos | | | ✔ |
| Recibir equipo dañado | | ✔ | ✔ |
| Registrar la reparación o marcar el equipo como irreparable | | ✔ | |
| Devolver equipo reparado | | ✔ | ✔ |
| Dar de baja equipos | | | ✔ |
| Catálogo de materiales | | ✔ | ✔ |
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

## Requisitos

- PHP 8.1 o posterior con las extensiones `pdo_pgsql` y `mbstring`.
- PostgreSQL 14 o posterior y la herramienta `psql`.

## Instalación local

1. Copiar `.env.example` como `.env` y escribir los datos de conexión.
2. Crear la base de datos: `psql -U postgres -d postgres -f sql/crear_base_datos.sql`
3. Crear las tablas: `psql -U postgres -d siclo -f sql/esquema.sql`
4. Cargar los centros de trabajo: `psql -U postgres -d siclo -f sql/datos_iniciales.sql`
5. Crear el primer administrador: editar las variables de `crear_usuarios.php` y abrirlo desde
   `http://localhost:8000/crear_usuarios.php` o con `php crear_usuarios.php`.
6. Iniciar el servidor desde la carpeta del proyecto: `php -S localhost:8000`.
   Para comprobar la conexión: `http://localhost:8000/prueba_conexion.php`.

## Estructura del proyecto

```
config/         Conexión a PostgreSQL, carga del .env y zona horaria
includes/       Encabezado, pie, estados, unidades, carga de reportes y estilos de los formatos
lectores/       Inventario, alta, edición, recepción, devolución y baja
reportes/       Reporte de falla, historial del usuario, detalle del reporte y formatos de recepción y entrega
reparaciones/   Reparaciones, catálogo de materiales, historial e indicadores
historial/      Historial general y por equipo
img/            Imágenes de los conectores (USB y DB17)
sql/            crear_base_datos.sql, esquema.sql, datos_iniciales.sql y migracion_actualizacion.sql
```

## Seguridad

- Las contraseñas se guardan cifradas con `password_hash`.
