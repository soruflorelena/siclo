# SICLO

Sistema web para el control de lectores ópticos en centros de trabajo de CFE.

Proyecto de residencias profesionales.

SICLO lleva el inventario de los lectores ópticos y registra sus reportes de falla, la recepción en TIC's,
las reparaciones y la devolución. También permite consultar el historial de cada equipo y los indicadores de operación.

## Perfiles de usuario

| Función | Usuario | Técnico | Administrador |
|---|:---:|:---:|:---:|
| Reportar fallas y ver su historial de reportes | ✔ | | |
| Consultar reportes y descargar los formatos de recepción y entrega (PDF) | ✔ | ✔ | ✔ |
| Consultar el inventario y el historial de cada equipo | | ✔ | ✔ |
| Recibir equipo dañado y devolver equipo reparado | | ✔ | ✔ |
| Registrar la reparación (con materiales o por garantía) | | ✔ | |
| Catálogo de materiales, historial de reparaciones e indicadores de materiales | | ✔ | ✔ |
| Alta, edición y baja de equipos | | | ✔ |
| Gestión de usuarios | | | ✔ |
| Historial general e indicadores generales | | | ✔ |

## Ciclo de vida de un equipo

```
ACTIVO → PENDIENTE RECEPCION → EN REVISION → REPARADO → ACTIVO
EN REVISION → (irreparable) → BAJA
```

## Reglas generales

- Cada equipo pertenece a un centro de trabajo y su etiqueta de inventario es única.
- Un equipo no puede tener dos reportes activos al mismo tiempo.
- Solo el administrador puede cambiar el centro de trabajo de un equipo o darlo de baja.
- Las cantidades de materiales son enteras. Las refacciones se descuentan al usarse y los consumibles cuando se terminan.
- Cada movimiento queda registrado en el historial del equipo.

## Requisitos

- PHP 8.2 o posterior con las extensiones `pdo_pgsql` y `mbstring`.
- PostgreSQL 14 o posterior.

## Instalación local

1. Copia `.env.example` como `.env` y escribe los datos de conexión (variables `SICLO_DB_*`).
2. Crea la base de datos y las tablas:
   ```
   psql -U postgres -d postgres -f sql/crear_base_datos.sql
   psql -U postgres -d siclo -f sql/esquema.sql
   psql -U postgres -d siclo -f sql/datos_iniciales.sql
   ```
3. Crea el primer administrador: `php crear_admin.php RPE "NOMBRE COMPLETO" CONTRASEÑA`
4. Inicia el servidor: `php -S localhost:8000` y abre `http://localhost:8000`.

## Seguridad

- No subir al repositorio `.env` ni respaldos de la base de datos.
- Las contraseñas se guardan cifradas con `password_hash`.
