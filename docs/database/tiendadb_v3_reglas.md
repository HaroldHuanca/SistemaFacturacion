# TiendaDB v3 — decisiones y contrato de implementación

## Alcance y estado

Esquema preliminar para una tienda peruana, con PC Linux como servidor y clientes LAN. El diseño físico se actualiza junto con las migraciones documentadas. `tiendadb_v3.sql` es una instalación nueva, no un script de migración. Requiere MySQL 8.0.16+ o MariaDB 10.6+ (compatibilidad propuesta, por probar). Revisión estática: 37 tablas, 5 vistas, 1 procedimiento; se comprobaron los tipos de las 64 columnas participantes en claves foráneas. No ejecutado contra un motor real en esta revisión. No contiene datos de clientes, certificados ni claves SOL. No es un facturador listo para producción.

## Reglas confirmadas por el usuario

- RN-01: Las ventas individuales se registran pendientes de cobro. El pago se confirma únicamente tras verificar la recepción del efectivo. El sistema debe ofrecer corrección/anulación auditada de errores.
- RN-02: Todos los clientes autorizados visualizan los registros del día, ordenados por ID descendente. Zona horaria comercial: America/Lima; configurar cada conexión de BD a -05:00 y modo SQL estricto.
- RN-03: Al confirmar una venta individual se descuenta stock inmediatamente, dentro de la misma transacción.
- RN-04: Permitir stock negativo y mostrar advertencia. Nunca omitir el movimiento.
- RN-05: Un producto puede tener varias presentaciones, cada una con código de barras opcional, equivalencia positiva y precio propio. Todas consumen las mismas existencias en unidad base.
- RN-06: `productos.precio_compra` es el último costo unitario de adquisición, no un costo promedio. Guardar los costos históricos; el método de valoración contable requiere validación con el contador. Para el último costo operativo con descuentos o bonificaciones, se divide el importe neto entre las unidades base pagadas.
- RN-07: Efectivo como único medio habilitado inicialmente en la aplicación. El catálogo `tbl_medios_pago` incluye una bandera `habilitado`: solo EFECTIVO está habilitado inicialmente. El backend debe verificarla.
- RN-08: Lectores USB independientes, con ruta predeterminada a ventas individuales y reserva temporal explícita para otros módulos.
- RN-09: Una ubicación de existencias inicial (Tienda principal), movimientos auditables y posibilidad de ampliar a almacenes.

## Decisiones de diseño

- Catálogos especializados con claves `TINYINT UNSIGNED` de un byte, códigos textuales estables únicamente en los catálogos y claves foráneas al catálogo correcto. `vw_estados` reúne los 11 catálogos para consulta. No renumerar IDs ni cambiar el significado histórico de los códigos. `activo` se conserva como bandera separada. Los códigos legacy de eliminado se convierten a su clasificación original y activo=false cuando corresponda. Una clasificación `NO TRIBUTA` antigua requiere revisión del contador, no una exclusión automática. Una entrega gratuita es una naturaleza de operación distinta de la afectación IGV; requiere valor referencial y código fiscal aplicable en la emisión. Una bonificación de compra se representa en `tbl_bonificaciones`.
- `tbl_ventas` contiene todas las ventas reales; `tbl_venta_individual` contiene sus líneas, visibles en tiempo real. `tbl_venta_detalles` es una vista de lectura de las mismas líneas. Los documentos fiscales están en `tbl_comprobantes` y no alteran stock ni vuelven a cobrar.
- El escaneo autónomo de una venta real de un solo producto usa `sp_registrar_venta_individual`. Para ventas con varias líneas, identificar la operación real y registrar una única cabecera de venta con sus líneas y pago en una transacción del backend. No convertir cada artículo de una operación mayor en una venta menor ficticia. La selección de filas para sumar es una consulta y no registra nuevos ingresos.
- Los datos tributarios de productos por revisar no excluyen ingresos; todas las ventas comerciales se conservan. `vw_ventas_pendientes_emision` muestra ventas vigentes con emisión pendiente, aunque ya tengan un XML local asociado. El contador debe confirmar el régimen, la obligación de emisión, códigos de afectación y procedimientos para adquisiciones sin sustento. Los documentos internos no sustituyen los comprobantes obligatorios. La emisión agrupada solo procede en los supuestos normativos, sobre operaciones completas, no sobre productos arbitrariamente seleccionados.
- Los detalles históricos guardan descripción, presentación, factor, cantidad, precio, descuento y afectación de la operación. No recalcular ventas antiguas con precios actuales. `tbl_comprobante_detalles` conserva los datos fiscales definitivos.
- No hay triggers de stock: una única capa de escritura transaccional. El procedimiento SQL es una implementación de referencia del caso de venta autónoma. No ejecutar además un descuento de stock desde Laravel para esa misma venta. Para compras, ajustes, anulaciones y operaciones con varias líneas, implementar servicios transaccionales antes de permitir esas operaciones en producción.

## Contrato de operaciones comerciales

### Registro individual autónomo

1. Autenticar al usuario y dispositivo en API. Resolver ruta de hardware, y validar que representa una operación comercial real. Si la ruta es otro módulo, entregar solo el código escaneado, sin registrar venta ni tocar stock.
2. Generar UUID por solicitud; conservar el mismo UUID durante reintentos. Una segunda lectura física intencional tiene UUID distinto. Validar que el actor corresponde al dispositivo y sus permisos (el procedimiento no sustituye autenticación).
3. Ejecutar `CALL sp_registrar_venta_individual_pendiente(usuario, dispositivo, presentacion, cantidad, uuid, solicita_comprobante)` en conexión autónoma, no dentro de otra transacción. El procedimiento gestiona su propia transacción.
4. El procedimiento registra cabecera, línea y movimiento; bloquea fila de inventario, permite saldo negativo y devuelve advertencia. La API publica actualización solo después del COMMIT. Los clientes vuelven a consultar tras reconexión.
5. La API confirma el pago por separado con bloqueo de la venta y auditoría del usuario. Un reintento devuelve el pago existente.
6. La suma rápida solo consulta IDs seleccionados y excluye anulaciones de los totales operativos. No crea otra venta ni un nuevo pago.

### Recepción de compras

Bloquear compra y existencias correspondientes, comprobar que no se recibió antes, registrar movimientos positivos de detalles y bonificaciones, actualizar existencias y calcular el último costo por unidad base pagada, calcular total y marcar RECIBIDA dentro de la misma transacción. No actualizar stock al crear un borrador. Repetición de recepción debe ser idempotente. Una recepción anterior no debe sobrescribir un costo posterior. Las compras sin sustento se registran con su condición documental real.

### Anulación total y correcciones pendientes

No borrar operaciones confirmadas; registrar reversos vinculados a los movimientos originales, corregir estado comercial y pago según lo que realmente ocurrió, guardar motivo y auditoría. Si hay comprobante emitido, aplicar el mecanismo tributario correspondiente; no modificar XML aceptado. Un error de escaneo se corrige por reverso, no borrando la línea. El administrador puede anular una venta de una sola línea, cobrada en efectivo, solo después de confirmar la devolución total e indicar el motivo. Quedan pendientes las devoluciones parciales y el tratamiento de operaciones con comprobante asociado.

### Lectores USB

Un adaptador Python/evdev o equivalente identifica físicamente cada lector y publica a una API local autenticada. Una reserva de `tbl_lector_rutas` es exclusiva por lector. Usar token y vencimiento; crear, renovar y liberar reserva bloqueando primero la fila de dispositivo para coordinarse con el procedimiento. Si una reserva expira mientras se utiliza otro módulo, pausar ese lector hasta liberar o recuperar su ruta, evitando ventas accidentales. Enviar el código al cliente que posee la reserva; las lecturas de inventario/compra/producto no generan ventas. Evitar capturar teclados normales y ejecutar como root; usar permisos específicos. El SQL no incluye el adaptador ni servidor WebSocket.

### Facturación electrónica (pendiente de implementar y validar)

Emitir a partir de ventas comerciales completas; comprobar que toda operación obligada queda cubierta, que el receptor y el documento son correctos, y que no existen asignaciones duplicadas. Reservar correlativo bloqueando la serie; persistir metadatos del documento y trabajo de envío en una transacción de BD, siguiendo el protocolo de almacenamiento de archivos que se describe abajo. Worker independiente gestiona envíos, consultas, reintentos y CDR; no volver a contabilizar venta ni descontar stock. No reutilizar correlativos ni reenviar documentos históricos durante migración. La estructura es una base: faltan validaciones UBL, procedimientos asíncronos, resúmenes/tickets de documentos agrupados, notas y reglas de rechazo/reemisión. No habilitar emisión real hasta validar con SUNAT y contador.

## Consultas

```sql
SELECT * FROM vw_ventas_individuales_hoy ORDER BY id DESC;
SELECT * FROM vw_stock_alertas WHERE stock_negativo=1;
SELECT * FROM vw_ventas_pendientes_emision ORDER BY fecha_hora;
```

## Pruebas de aceptación requeridas (no ejecutadas)

| ID | Escenario | Resultado esperado |
|---|---|---|
| T01 | Stock 5; venta autónoma de 7 | Stock -2, advertencia y movimiento -7 |
| T02 | Reintentar T01 con mismo dispositivo y UUID | Una sola venta y movimiento. El pago solo aparece tras confirmar el cobro. |
| T03 | Dos dispositivos venden 4 y 3 con stock 5 | Stock -2, dos movimientos consistentes, sin pérdida de actualización |
| T04 | Venta de caja de 24 con stock 100 | Stock 76, precio de caja registrado |
| T05 | Cambiar precio y equivalencia después de venta | La línea anterior conserva sus valores |
| T06 | Escaneo con lector reservado para compras | No se crea venta ni se descuenta stock |
| T07 | Dos clientes consultan y seleccionan las mismas filas | Mismo saldo; la selección no crea pagos ni movimientos |
| T08 | Registrar compra de 24 con 6 bonificadas, al recibir | Entrada total 30, dos movimientos, sin duplicación al reintentar |
| T09 | Anular venta registrada | Un reverso auditado, corrección de pago y tratamiento fiscal según estado |
| T10 | Emitir comprobante para una venta | No cambia inventario ni recaudación |
| T11 | Intentar asignar dos comprobantes originales a una venta | Restricción única impide duplicación |
| T12 | Producto con afectación por revisar | Venta permanece registrada y visible para revisión tributaria |
| T13 | Cambio de día en Lima | Vista solo muestra registros de la nueva fecha |
| T14 | Fallo tras insertar línea y antes de confirmar | Rollback de venta, pago, saldo y movimiento |

## Pendientes para cerrar el diseño

- Identificar cómo se delimita la venta real de varios productos a un cliente si todos los lectores registran directamente; confirmar si se requiere una sesión de atención compartida o un identificador de operación. El monto fiscal se calcula sobre la venta completa, no por escaneo.
- Política de reembolso, devoluciones parciales y ajustes; campos de caja y egresos si se requiere arqueo; pagos de compras; unidades y precisión de importes según SUNAT.
- Régimen tributario, tipos de comprobante, documentos de adquisición y tratamiento de perecibles, verificados por el contador. No existe marca de exclusión fiscal automática.
- Pruebas del DDL en la versión instalada de MySQL/MariaDB y pruebas de concurrencia. Restringir escrituras directas; solo servicios autorizados y vistas de lectura; cuentas y secretos fuera del repositorio.
- Migración de esquema/datos legacy en copia de pruebas: reconciliar productos/presentaciones, existencias iniciales, estados, ventas y comprobantes históricos. No aplicar ventas históricas nuevamente al stock ni enviarlas a SUNAT.


## Cambios físicos de V3

- TINYINT UNSIGNED: catálogos, unidades, almacenes; SMALLINT UNSIGNED: usuarios, dispositivos, categorías, productos, proveedores, empresas y series; MEDIUMINT UNSIGNED: presentaciones y clientes; INT UNSIGNED: operaciones comerciales, movimientos, comprobantes, envíos y auditoría. Las FK replican exactamente el tipo de la PK. Vigilar capacidad de los catálogos y secuencias (los IDs eliminados no se reciclan). `tbl_venta_individual.id` admite hasta 4 294 967 295.
- Cantidades, existencias y factores de conversión: DECIMAL(9,3), rango firmado ±999999.999; precios/costos: DECIMAL(10,4), máximo 999999.9999; importes de línea y descuentos: DECIMAL(10,2), máximo 99999999.99; totales de cabecera: DECIMAL(12,2), máximo 9999999999.99. No usar float. Validar precisión y rango en la API antes de SQL; el motor puede redondear parámetros al convertirlos al tipo declarado. La cantidad base debe ser exactamente representable con tres decimales: si no, rechazar la operación y revisar unidad/presentación. Los campos fiscales de cantidad y valor/precio unitario y referencial conservan DECIMAL(16,6), sujetos a verificación de las reglas UBL vigentes.
- Los ENUM de dispositivo, módulo de lectura y naturaleza de operación se conservan: son conjuntos pequeños de valores y se almacenan compactamente. No confundir `tbl_afectaciones.id` con el código oficial SUNAT de afectación de cada línea fiscal.
- IDs de catálogos que intervienen en las reglas: afectación POR_REVISAR=4; estado venta REGISTRADA=1; estado fiscal PENDIENTE=1 y REVISION=3; medio EFECTIVO=1; movimiento VENTA=1. Consultar `vw_estados` para todos los demás. Usar enums/constantes PHP con estos valores, no números mágicos dispersos. En migraciones Laravel utilizar `unsignedTinyInteger`, `unsignedSmallInteger`, `unsignedMediumInteger` y `unsignedInteger`, no `foreignId` indiscriminadamente.

## Almacenamiento tributario en Linux

Raíz configurable sugerida: `/var/lib/tienda/documentos/`, fuera de la raíz pública de Nginx. Las rutas en la BD son relativas a esa raíz, ASCII y generadas por el servidor. Ejemplo: `2026/12/01/F001-00000001.xml`. No aceptar rutas arbitrarias suministradas por clientes ni permitir `..`, rutas absolutas o enlaces simbólicos fuera de la raíz. Acceso por endpoint autenticado, permisos mínimos del usuario de servicio; certificado y secretos fuera de la raíz documental y de Git.

- `tbl_comprobantes`: ruta_xml, hash_xml, tamano_xml; ruta_pdf, hash_pdf, tamano_pdf (PDF opcional).
- `tbl_envios_sunat`: ruta_cdr, hash_cdr, tamano_cdr; ruta_zip_envio, hash_zip_envio, tamano_zip_envio (ZIP de solicitud si se conserva).
- Cada triple es completamente nulo o completamente informado con tamaño positivo. Hash SHA-256 de los bytes originales: `BINARY(32)`, no texto hexadecimal. El tamaño está expresado en bytes. Usar `hash_file('sha256', $ruta, true)` en PHP.
- Protocolo: escribir en temporal del mismo sistema de archivos, verificar hash/tamaño, sincronizar archivo y directorio según durabilidad requerida y renombrar atómicamente a un nombre inmutable; después confirmar las referencias y trabajo de cola en BD. Si falla la BD, reconciliar archivos huérfanos; si falta un archivo referenciado o el hash no coincide, detener el envío y alertar. No pretender que un rollback SQL deshace una escritura en disco. Nunca sobrescribir un XML firmado ni un CDR histórico. Usar rutas distintas para versiones e intentos cuando corresponda.
- Respaldar BD y documentos con un punto de consistencia común (por ejemplo, pausar escritores durante la captura), verificar hashes y realizar pruebas periódicas de restauración. Mantener la retención según obligaciones tributarias verificadas; un PDF regenerable puede no almacenarse si la normativa y necesidades del negocio lo permiten. La V3 incluye metadatos para documentos de emisión y envío; si se digitalizan documentos recibidos de proveedores, definir sus metadatos/adjuntos antes de implementar esa función.
- Ni el DDL ni el procedimiento crean directorios, generan archivos o envían a SUNAT: corresponde al backend y al worker. La estructura fiscal sigue siendo preliminar.

## Pruebas adicionales para V3 (pendientes de ejecución)

| ID | Escenario | Resultado esperado |
|---|---|---|
| T15 | Insertar una afectación inexistente | FK rechaza operación |
| T16 | Cantidad 0.125 kg, factor 1 | Descuento exacto 0.125 |
| T17 | Cantidad 0.001 y factor 0.001 | Rechazo: unidad base no representable |
| T18 | Guardar solo ruta XML sin hash/tamaño | CHECK rechaza operación |
| T19 | Archivo XML alterado tras guardar su hash | Worker detecta discrepancia y no envía |
| T20 | Fallo entre renombrado de archivo y commit | Reconciliación detecta archivo huérfano, no duplica comprobante |
| T21 | Restaurar respaldo | Referencias, tamaños y hashes coinciden con archivos |

La V3 es un esquema de instalación nueva; no es una migración automática desde V1/V2. No ejecutar sobre la base del negocio ni importar registros reales hasta probar en una instancia aislada y diseñar la migración. Sigue pendiente definir el límite entre ventas a distintos clientes en el flujo de escaneo compartido, así como completar y verificar el módulo tributario. Todas las operaciones comerciales reales deben conservarse; no se filtran por falta de sustento de adquisición ni por afectación pendiente.
