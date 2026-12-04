# Despliegue de SICLO con respaldo

Pasos para instalar SICLO en otro equipo o servidor usando el respaldo de la base de datos incluido en la entrega.

## Contenido de la entrega

- Código del sistema.
- `respaldo_siclo.sql`: base de datos completa (tablas y datos).
- `GUIA.md`: guía de uso.

## Requisitos

- PHP 8.2 o posterior con las extensiones `pdo_pgsql` y `mbstring`.
- PostgreSQL 14 o posterior. Para restaurar, usar `psql` de la versión 18 o posterior (la misma con la que se generó el respaldo).

## 1. Restaurar la base de datos

Crear una base vacía y cargar el respaldo:

```
psql -U postgres -d postgres -f sql/crear_base_datos.sql
psql -U postgres -d siclo -f respaldo_siclo.sql
```

El respaldo ya contiene las tablas, por lo que no se ejecutan `esquema.sql` ni `datos_iniciales.sql`. Los usuarios existentes se conservan con sus contraseñas, así que tampoco es necesario `crear_admin.php`.

## 2. Configurar la conexión

Copiar `.env.example` como `.env` y escribir los datos de la base:

```
SICLO_DB_HOST=127.0.0.1
SICLO_DB_PORT=5432
SICLO_DB_NAME=siclo
SICLO_DB_USER=postgres
SICLO_DB_PASSWORD=contraseña
```

## 3. Publicar el sistema

### Opción A: servidor propio (Apache)

1. Copiar el proyecto a la carpeta del servidor web, por ejemplo `/var/www/siclo`.
2. Configurar Apache para que esa carpeta sea la raíz del sitio.
3. Abrir `http://IP_DEL_SERVIDOR`.

Para pruebas en un equipo local basta con `php -S localhost:8000` dentro de la carpeta del proyecto.

### Opción B: Railway

1. Crear un proyecto en Railway, agregar el servicio PostgreSQL y un servicio desde el repositorio de GitHub.
2. En las variables del servicio del sistema:
   ```
   SICLO_DB_HOST=${{PostgreSQL.PGHOST}}
   SICLO_DB_PORT=${{PostgreSQL.PGPORT}}
   SICLO_DB_NAME=${{PostgreSQL.PGDATABASE}}
   SICLO_DB_USER=${{PostgreSQL.PGUSER}}
   SICLO_DB_PASSWORD=${{PostgreSQL.PGPASSWORD}}
   ```
3. Cargar el respaldo desde el equipo local con la variable `DATABASE_PUBLIC_URL` del servicio PostgreSQL:
   ```
   psql "DATABASE_PUBLIC_URL" -f respaldo_siclo.sql
   ```
4. En Settings → Networking, generar el dominio público.

## 4. Verificar

- Iniciar sesión con un usuario existente.
- Revisar que aparezcan los lectores, reportes y materiales.
- Descargar un formato PDF de recepción o entrega.

## Generar un respaldo nuevo

```
pg_dump -U postgres -d siclo --no-owner --no-privileges -f respaldo_siclo.sql
```

En Railway se usa `pg_dump "DATABASE_PUBLIC_URL" --no-owner --no-privileges -f respaldo_siclo.sql`.

El respaldo contiene datos de CFE y contraseñas cifradas: no subirlo al repositorio.
