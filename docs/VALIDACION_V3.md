# Validación de TiendaDB V3

Se cargó el DDL íntegro en MariaDB 13.1.2. La instancia temporal se inició como usuario local mediante `mariadb-install-db` y `mariadbd --skip-networking`, con directorio y socket propios bajo `/tmp/tienda-fase0`. Antes de importar se verificaron `SELECT DATABASE()` y `SHOW GRANTS`: la cuenta de validación tenía permisos solo en `tienda_v3_validacion`. La copia SQL omitió `CREATE DATABASE` y dirigió `USE` al esquema aislado. El original se conservó.

## Resultados ejecutados

- 37 tablas InnoDB, 5 vistas consultadas y 1 procedimiento ejecutado. Las 64 columnas de FK coincidieron con sus columnas referenciadas en `COLUMN_TYPE`. La vista de estados devolvió 45 filas de referencia.
- Con registros ficticios se verificaron T01–T06, T11–T12, el límite inferior del día de Lima (T13) y T14–T18. T06 verificó que el procedimiento rechaza un lector reservado. T14 deshabilitó el efectivo tras preparar la venta para forzar rollback de cabecera, línea, pago y stock. T11 y T18 verificaron restricciones de duplicación y metadatos incompletos.
- T03 lanzó dos clientes en paralelo. Una ejecución devolvió `1020 Record has changed since last read`; al reintentar con la misma clave se obtuvieron dos movimientos, desplazamiento total de -7 y saldo -2. Falta probar carga sostenida, orden de bloqueos en escrituras de varios productos y concurrencia con futuros servicios.
- Pendientes T07–T10 y T19–T21, cambio real de sesión alrededor de medianoche y compatibilidad con versiones de MySQL u otras versiones de MariaDB.

## Hallazgos de diseño

| Área | Hallazgo |
| --- | --- |
| Catálogos, identidad y dispositivos | Tipos pequeños y códigos únicos preservan referencias estables. Algunas banderas booleanas admiten otros valores en DDL. La correspondencia usuario, lector, destino y permisos se valida en aplicación. Revisar capacidad de IDs pequeños. |
| Catálogo e inventario | Las FK compuestas vinculan presentación y producto y cada saldo tiene PK producto/almacén. Comparar con planes reales el índice explícito `tbl_venta_individual(id_venta)`, que también satisface la FK, y los índices explícitos con cola de PK que InnoDB agrega internamente en índices secundarios. Los reversos tienen referencia única, pero la relación con cantidad de signo opuesto, producto y almacén debe validarse transaccionalmente. |
| Ventas y compras | Cabecera, líneas, pagos y movimientos requieren coherencia entre tablas que las FK por sí solas no imponen. La clave dispositivo/UUID sirve a la venta autónoma; falta diseñar idempotencia para una cabecera con varias líneas. El procedimiento calcula la fecha en la sesión, comprueba el estado del actor y la reserva, y registra efectivo. Debe llamarse fuera de una transacción Laravel porque gestiona su propio COMMIT y ROLLBACK. Compras y anulaciones requieren casos de uso transaccionales propios. |
| Precisión | Cantidad y factor `DECIMAL(9,3)` pueden producir seis decimales; el procedimiento rechaza una cantidad base no representable, pero la coerción del parámetro puede redondear la entrada antes de validarla. Precio/costo `DECIMAL(10,4)`, línea/pago `DECIMAL(10,2)`, cabecera `DECIMAL(12,2)` y valores fiscales `DECIMAL(16,6)`. Validar desbordamientos del producto, importe y nuevo saldo. Un pago único puede exceder la capacidad del pago aunque el total quepa en la cabecera. |
| Vistas | La vista diaria depende de la zona horaria de la sesión y el orden requiere `ORDER BY id DESC` en la consulta. Pendientes de emisión incluye ventas registradas sin asignación, incluso las que requieren revisión fiscal. Las vistas de stock y estados sirven a consultas; evaluar planes con cardinalidades realistas. |
| Documentos fiscales | Restricciones de correlativo, asignación de venta y triples de archivos operativas en el DDL. La coherencia entre comprobante, venta, notas y totales requiere validación de servicio. Definir reemplazos tras rechazo y alcance de referencias, resúmenes, tickets y reglas UBL antes de implementar. |
