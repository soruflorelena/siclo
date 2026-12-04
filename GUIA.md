# Guía de uso de SICLO

Guía básica del funcionamiento del Sistema de Control de Lectores Ópticos.

## Inicio de sesión

Cada persona entra con su **RPE** y su **contraseña**. Según su rol, el panel principal muestra solo las opciones que le corresponden:

- **Usuario:** personal del centro de trabajo que usa los lectores y reporta sus fallas.
- **Técnico:** personal de TIC's que recibe, repara y devuelve los equipos.
- **Administrador:** personal de TIC's que controla el inventario, las bajas, los usuarios y los indicadores.

Para salir del sistema se usa **Cerrar sesión** en la parte superior. **Inicio** regresa al panel.

## Recorrido de un equipo

```
1. Reporte de falla (Usuario)            → Pendiente de recepción
2. Recepción en TIC's (Técnico o Admin)  → En revisión
3. Registro de reparación (Técnico)      → Reparado
4. Devolución (Técnico o Admin)          → Activo

Si el técnico lo marca como irreparable  → el Administrador lo da de baja
```

Cada paso queda guardado en el historial del equipo.

## 1. Reportar una falla (Usuario)

En el panel: **Registrar Falla**.

1. Selecciona el **centro de trabajo**.
2. Escribe el **número de serie** del lector. Si el equipo ya está registrado, sus datos se llenan solos.
3. Si es la primera vez que se reporta, completa la etiqueta, la marca y el tipo de conector (USB o DB17).
4. Escribe la **descripción de la falla** y la **fecha de la falla**, que no puede ser posterior a hoy.
5. Marca con clics en la imagen las zonas dañadas del equipo. Se pueden poner varias marcas.
6. El número de ticket y las observaciones son opcionales.
7. Pulsa **Registrar Falla**. El sistema da un **folio** (por ejemplo R-12345) y el equipo queda pendiente de recepción.

No se puede reportar un equipo que ya tiene un reporte activo, ni un equipo desde un centro de trabajo distinto al suyo.

En **Mi Historial de Fallas** el usuario consulta sus reportes y su estado, y puede descargar los formatos en PDF.

## 2. Recibir el equipo en TIC's (Técnico o Administrador)

En el panel: **Recibir Equipo Dañado**.

1. Elige el equipo de la lista de **equipos pendientes**.
2. Escribe el **RPE de quien recibe el equipo en TIC's**. Por defecto aparece el RPE de la sesión, y debe ser de un usuario registrado y activo.
3. Pulsa **Confirmar Recepción**. El equipo pasa a **En revisión**.

## 3. Registrar la reparación (Técnico)

En el panel: **Registrar Reparación**.

1. Elige el **equipo en revisión**.
2. Selecciona el **resultado**:
   - **Reparado en TIC's:** se registran las refacciones usadas (con cantidad) y se marcan los consumibles usados.
   - **Reparado por garantía:** no se registran materiales.
   - **Irreparable:** se propone la baja del equipo al administrador.
3. Escribe el **diagnóstico** y, si se quiere, el trabajo realizado.
4. Pulsa **Registrar**. Las refacciones usadas se descuentan del catálogo de materiales.

## 4. Devolver el equipo reparado (Técnico o Administrador)

En el panel: **Devolver Equipo Reparado**.

1. Elige el equipo de la lista de **equipos reparados**.
2. Escribe el **RPE de quien recibe el equipo** en el centro de trabajo.
3. Escribe las **actividades realizadas**, por ejemplo: se cambió el cable USB.
4. Pulsa **Confirmar Entrega**. El equipo vuelve a estar **Activo**.

Un equipo solo se puede devolver después de registrar su reparación.

## Formatos en PDF

Desde el detalle de cada reporte se descargan dos formatos en tamaño carta:

- **Reporte de falla:** datos del equipo, la falla, las marcas de daño y la recepción en TIC's.
- **Formato de entrega:** actividades realizadas y datos de la devolución.

Los formatos se llenan con los datos registrados hasta ese momento. Al recibir y al entregar el equipo se completan.

## Inventario de equipos (Técnico y Administrador)

- **Ver inventario:** lista de todos los lectores con su centro de trabajo y estado. Desde ahí se consulta el **historial** de cada equipo: sus asignaciones y movimientos.
- **Alta de lector nuevo** (Administrador): registra un equipo con su serie, etiqueta, marca, conector y centro de trabajo.
- **Editar equipo** (Administrador): cambia el centro de trabajo o la etiqueta. La serie no se modifica.

La etiqueta de inventario no se puede repetir entre equipos.

## Baja de equipos (Administrador)

En el panel: **Dar de Baja un Equipo**.

1. Elige el equipo. Los marcados como irreparables aparecen primero.
2. Selecciona el **motivo**: reemplazo, daño, pérdida, obsolescencia o retiro.
3. Opcionalmente agrega detalles del dictamen y pulsa **Confirmar Baja de Equipo**.

## Catálogo de materiales (Técnico y Administrador)

Hay dos tipos de material:

- **Refacción**: se descuenta según la cantidad usada en cada reparación.
- **Consumible**: en la reparación solo se marca como usado. Cuando se acaba un envase se pulsa **Se terminó 1**.

En el catálogo se puede:

- Agregar materiales nuevos con su tipo, unidad y existencia mínima.
- Registrar **entradas** y **salidas** de existencia.
- **Editar**, **desactivar** o **eliminar** un material. Solo se elimina si nunca se usó; si ya se usó, se desactiva.

Cuando la existencia llega al mínimo, aparece una alerta en el catálogo, en el panel y en los indicadores.

Todas las cantidades son números enteros.

## Historiales e indicadores

- **Historial de reparaciones** (Técnico y Administrador): reparaciones realizadas, con su resultado y los materiales usados.
- **Indicadores de materiales** (Técnico y Administrador): refacciones y consumibles más utilizados.
- **Historial general** (Administrador): todos los movimientos de todos los equipos.
- **Indicadores** (Administrador): estado de los equipos, fallas por centro, mes y conector, equipos con más fallas, tiempo promedio de reparación y bajas por motivo. Se pueden filtrar por fechas.

## Usuarios (Administrador)

- **Nuevo usuario:** se capturan el RPE, el nombre (se guarda en mayúsculas), el rol y la contraseña (mínimo 8 caracteres).
- **Gestionar usuarios:** buscar por RPE o nombre, editar, activar o desactivar y eliminar.

Un usuario desactivado no puede entrar al sistema. El sistema no permite quedarse sin al menos un administrador activo.
