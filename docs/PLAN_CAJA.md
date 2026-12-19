# Plan de acción para caja

## Cambios implementados

- Búsqueda con sugerencias en Ventas individuales, Ventas, Compras, Productos, Inventario, Clientes y Proveedores. Enter acepta la primera sugerencia o la resaltada con las flechas. El clic y Enter usan el mismo flujo y limpian el campo. En Ventas individuales, una presentación inequívoca de unidad entera registra una venta pendiente de una unidad. Para peso o varias presentaciones se abre un formulario compacto.
- La tabla de ventas muestra estados y acciones a partir de los valores de la API. La causa era la falta de celdas en la plantilla.
- Ventas y Compras tienen subsecciones de historial. El historial muestra las cabeceras de `tbl_ventas`, con sus totales y estados. La venta directa sigue en simulación.
- Ventas lee la serie y su correlativo previsto de la base. Calcula el mayor entre el contador de serie y el último correlativo registrado para esa serie, más uno. La simulación no reserva un número. B001 y F001 se verificaron con un emisor ficticio en MariaDB aislada. Mientras no haya series activas, Ventas ofrece B001 y F001 de demostración con numeración independiente y temporal. La empresa y las series reales se configurarán en el corte de facturación.

## Próximos incrementos

1. **Piloto USB de dos lectores.** Validar la detección con pyudev, vincular dos lectores y autorizar el servicio y los permisos puntuales tras comprobar la captura exclusiva y la recuperación ante fallos. Verificar que las lecturas sin reserva se conservan en la bandeja aunque la pantalla esté cerrada y solo generan una venta cuando un vendedor las confirma. Consultar [Lectores USB](LECTORES_USB.md).
2. **Venta directa e historial comercial.** Definir si su cierre confirma efectivo o lo deja pendiente. Implementar en una transacción la cabecera, las presentaciones, el movimiento de inventario y, si corresponde, el cobro. Después mostrar esas operaciones en el historial.
3. **Emisión y correlativos.** Configurar el emisor real y las series autorizadas. En emisión, bloquear la serie, verificar el contador frente a comprobantes existentes y persistir el correlativo con su restricción única. Separar generación y envío a SUNAT. Mantener el cierre fiscal y la venta trazables.
4. **Cierre diario y Android.** Incorporar las operaciones elegibles a la consolidación, conservando los vínculos originales. Compartir las APIs de ventas, cobro y lectores con Android. Validar el tope interno y la modalidad de emisión antes de usar el flujo en producción.

## Propuesta de rediseño del cierre diario

En el esquema vigente, cada alta de `tbl_venta_individual` crea automáticamente una cabecera en `tbl_ventas`. El rediseño propone que la captura, el cobro y el cierre sean operaciones separadas.

- **Captura.** `tbl_venta_individual` conserva la presentación, importe histórico, almacén, fecha y usuario. `id_venta` admite NULL hasta que la fila se asigne a una venta de cierre. El alta mantiene su idempotencia y su movimiento de inventario.
- **Cobro.** `tbl_cobros_agrupados` identifica una operación de un mismo cliente. Una tabla de vínculo entre el cobro y las filas individuales permite confirmar efectivo sin una cabecera en `tbl_ventas`. Se propone que `tbl_pagos` admita un vínculo al cobro de caja o a una venta directa, con una restricción para que cada pago tenga un único origen. Conservar los vínculos históricos durante la migración.
- **Cierre.** `tbl_ventas` identifica las ventas directas y las ventas especiales de cierre. Estas últimas se proponen vinculadas a un cierre único por fecha comercial y almacén. Con consumidor final sin identificar se usará la etiqueta interna `clientehabitual`. Seleccionar operaciones completas elegibles en orden de la fila individual más antigua, sin partir una operación. Antes de superar el tope interno, cerrar el grupo y abrir el siguiente. Crear y vincular grupos en una transacción, con protección ante reintentos y sin repetir pagos o movimientos.
- **Emisión.** El tope interno de S/ 200 organiza lotes de revisión. El artículo 15 contempla operaciones de hasta S/ 5 por consumidor final y describe una boleta al cierre por el total de operaciones elegibles. La modalidad de emisión debe validarse antes de convertir los lotes internos en comprobantes separados. Mantener fuera de la consolidación las operaciones con comprobante propio y las que lo requieran. `tbl_comprobante_ventas` conserva la trazabilidad entre ventas y documentos.
- **Pruebas y reinicio.** Usar un esquema aislado con datos ficticios, en vez de vaciar tablas vinculadas del entorno habitual. Probar captura sin cabecera, cobro previo al cierre, orden y límite de los grupos, pendientes, solicitudes de comprobante, repetición del cierre e invariancia de pagos e inventario.

La implementación y el tratamiento de los bordes se describen en la sección siguiente.

[Reglamento de Comprobantes de Pago, artículo 15](https://www.sunat.gob.pe/legislacion/comprob/regla/capituloIV.pdf#page=55)

## Cierre interno implementado

La migración `2026_12_06_090000` permite capturas sin cabecera mediante `sp_registrar_linea_caja`. Conserva las cabeceras anteriores, los pagos históricos y sus movimientos. Las capturas nuevas guardan su almacén y la solicitud de comprobante original. **Pago recibido** usa `tbl_cobro_lineas` y registra un solo pago de la operación antes del cierre.

El administrador abre **Historial de ventas → Cerrar caja**. Para la fecha seleccionada, el cierre ordena las operaciones cobradas por su primera fila. El rango habitual es **S/ 150 a S/ 200**, con S/ 200 como máximo inclusivo. Se puede cerrar un lote por debajo de S/ 150 si no cabe la siguiente operación o acaba el día, siempre que sume al menos S/ 30. Un grupo inferior a S/ 30 se conserva para un cierre posterior. Las operaciones pendientes de cobro, con solicitud de comprobante individual, superiores a S/ 200 o inconsistentes quedan fuera de la agrupación. Cada grupo conserva sus filas, fechas y cobros originales.

Los lotes quedan como ventas internas de `clientehabitual` en revisión fiscal. Se excluyen de la vista de pendientes de emisión. El arrastre es operativo y no altera el día comercial ni sustituye el cumplimiento fiscal de ese día. La agrupación tributaria y la emisión a SUNAT siguen pendientes. Las líneas de un cobro conjunto o de un cierre requieren su propio flujo de devolución.

## Generación de boletas desde ventas individuales

El pedido de agrupar líneas por un umbral aleatorio, repartir horas de emisión y arrastrar restos al siguiente día requiere revisar el cierre tributario antes de implementar el envío. El artículo 15 del Reglamento contempla una boleta al final del día por el total de operaciones con consumidores finales de hasta S/ 5 por operación que queden sin comprobante. Un cobro conjunto representa una operación completa. El sistema debe conservar la fecha y hora reales de la operación y de la emisión. [Reglamento de Comprobantes de Pago](https://www.sunat.gob.pe/legislacion/comprob/regla/capituloIV.pdf#page=55)

El flujo propuesto emite por operación completa cuando corresponda y consolida únicamente las operaciones elegibles de la misma fecha. Puede mostrar totales agrupados por presentación, precio y afectación en el cierre sin perder el vínculo entre cada línea y su cobro. Un cobro que incluya POR_REVISAR requiere revisión de la operación completa. El envío por lote puede procesar comprobantes válidos con trazabilidad individual y usar el Resumen Diario para informar boletas según el canal de emisión aplicable. [Boleta electrónica y envío de resúmenes](https://cpe.sunat.gob.pe/tipos_de_comprobantes/boleta)
