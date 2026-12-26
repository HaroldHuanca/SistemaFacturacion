# Ventas individuales y cobro en efectivo

Abre **Ventas individuales** desde **Mi sesión**. En la web, busca el producto y elige la presentación. Se registra automáticamente 1.00, incluso si se vende por peso. El registro se refiere a una operación real de una sola línea. La fila se registra sin cabecera en `tbl_ventas` y nace **Pendiente de cobro** y el inventario se actualiza en ese momento, con advertencia si queda negativo.

Pulsa el lápiz **Cambiar cantidad** en una captura pendiente de hoy. Acepta punto o coma y hasta tres decimales compatibles con la unidad base. Se conserva el precio registrado, se ajusta el stock por la diferencia y se actualiza el importe seleccionado.

**Seleccionar todas las pendientes** incluye todas las páginas de hoy en el momento de pulsar el botón. Úsalo solo si todas corresponden al mismo cobro. Puedes desmarcar filas o usar **Limpiar selección**. El máximo por cobro es de 100 filas.

Cuando recibas el dinero, selecciona **Pago recibido** y verifica el importe que muestra la confirmación. La venta cambia a **Cobrada**. Esta acción registra el pago completo y el usuario que lo confirmó. Repetir la acción devuelve el pago existente y conserva el saldo de inventario. Las ventas previamente pagadas mantienen su estado.

La lista muestra por defecto el día comercial de Lima y ordena por ID descendente. El selector permite consultar días anteriores.

| Método | Ruta | Resultado |
| --- | --- | --- |
| GET | `/api/v1/ventas-individuales?fecha=AAAA-MM-DD&page=1` | Consulta paginada con estado de cobro |
| POST | `/api/v1/ventas-individuales` | Registra una venta pendiente o recupera el resultado de un reenvío |
| POST | `/api/v1/ventas-individuales/{id}/cobro` | Confirma el efectivo o devuelve el pago existente |
| POST | `/api/v1/ventas-individuales/{id}/anulacion` | Anula una captura pendiente o un cobro íntegro en efectivo |

El alta recibe `presentacion`, `cantidad` como cadena decimal, `solicitud_id` como UUID v4 y `solicita_comprobante` opcional. El cobro recibe `efectivo_confirmado: true` y utiliza el ID de la línea que devuelve el alta. Laravel obtiene el usuario y la caja web del servidor. La confirmación bloquea la cabecera y guarda el pago junto con la auditoría.

Si se pierde la respuesta del alta, mantén abierta la pestaña y usa **Reintentar solicitud**. La interfaz conserva el UUID y los datos al recargar esa pestaña. Si se pierde la respuesta de cobro, actualiza el listado y, si el estado sigue pendiente, confirma sobre la misma venta.

La migración de cobros crea `sp_registrar_venta_individual_pendiente` y usa `tbl_auditoria` de V3. La caja web de Tienda principal está habilitada. En un entorno nuevo se habilita con `php artisan ventas:habilitar-caja-web`. El procedimiento original se conserva por compatibilidad histórica. Laravel llama al nuevo para las altas.

## Anulación total

El administrador puede usar **Anular** en una captura pendiente o en un cobro vigente. El formulario ofrece motivos como **Producto en mal estado**, **No pagó** y **Otro motivo**. La API recibe `motivo`. Si hubo efectivo, el operador devuelve el importe y envía además `reembolso_confirmado: true`.

Si el cobro reúne varias capturas, la pantalla muestra el importe completo y la cantidad de líneas que se anularán. La transacción revierte el pago cuando corresponde, repone el inventario de todas las líneas y registra el motivo. Un reintento devuelve el reverso existente. Las líneas incorporadas al cierre y las ventas con comprobante asociado requieren su propio flujo de corrección.

## Pago recibido por selección

En web y Android, el vendedor verá las ventas individuales del día comercial con su estado de cobro. Al recibir dinero, seleccionará una o varias filas pendientes que correspondan a **una misma venta** y pulsará **Pago recibido**. El sistema mostrará el total de la selección. El registro confirmado persistirá qué filas pertenecen a esa operación, el importe y el vendedor que recibió el efectivo. Una fila puede quedar incluida en una sola operación de cobro. Las ventas a clientes distintos se confirman por separado aunque se atiendan en paralelo.

La API compartida volverá a verificar el estado de todas las filas y confirmará la selección completa en una transacción. Si otro vendedor ya cobró alguna fila, se rechazará toda la solicitud y se actualizará la lista antes de volver a seleccionar. El reenvío de la misma solicitud confirmada recuperará el resultado original. El cobro conserva los movimientos de inventario ya generados por el registro individual.

En web, después de confirmar la transacción el estado se refleja mediante consultas periódicas a la API. Al reconectar, los clientes consultarán la API para recuperar el estado persistido. El cierre diario usará las operaciones completas confirmadas para evaluar qué ventas pueden ir a la boleta consolidada de `clientehabitual`; la agrupación de caja y la consolidación fiscal son operaciones distintas.

El flujo está implementado en web. La aplicación Android todavía está pendiente.

Los cobros nuevos se guardan en caja antes del cierre. El módulo de [cierre de caja](PLAN_CAJA.md) vincula posteriormente las filas elegibles a sus cabeceras internas.

## Boleta al confirmar el cobro

**Pago recibido** guarda un solo pago por operación. Cada cobro con importe positivo en líneas gravadas, exoneradas o inafectas crea una venta para `clientehabitual` y genera su boleta local, incluso por debajo de S/ 5.00. Las líneas POR_REVISAR aparecen señaladas con el número del cobro y requieren tratamiento separado. Se conserva el cobro íntegro y el inventario descontado al capturar cada línea. La hora de emisión es la de generación del comprobante. Un reintento conserva el mismo pago y folio.

Debe haber una serie de boleta activa. Para **Pago recibido**, `COMPROBANTES_SERIE_CAJA` acepta el código (por ejemplo, `B001`) o el ID numérico. Si varios emisores activos comparten ese código, usa el ID. Sin configurar se exige una sola serie de boleta activa. La confirmación de un cobro que requiere boleta espera hasta que el comprobante pueda guardarse. Los cobros superiores a S/ 700 con cliente habitual requieren revisar la identificación del receptor.

Un cobro compuesto solo por líneas POR_REVISAR se conserva para el contador sin crear una cabecera de venta ni consumir un correlativo. Los cobros históricos que quedaron pendientes con la regla anterior mantienen su estado. El XML se guarda al cobrar. El PDF se genera al abrirlo o imprimirlo. El envío nocturno queda pendiente.

## Productos repetidos en un cobro

Al confirmar **Pago recibido**, la boleta agrupa los escaneos del mismo producto y presentación con el mismo factor, precio y condiciones tributarias. Suma las cantidades y los importes ya redondeados por captura. Tres botellas de S/ 2,50 aparecen una vez con cantidad 3 e importe S/ 7,50. Un paquete de ese producto conserva su propio renglón. El historial muestra el número de detalles emitidos.

La cabecera está en `tbl_ventas`. Cada detalle agrupado se guarda en `tbl_comprobante_detalles` antes de terminar la transacción del cobro. El XML y los PDF usan esos mismos importes. Para conciliar el inventario se conservan todas las capturas de `tbl_venta_individual` con su `id_venta`. La referencia del detalle apunta a la primera captura del grupo. Las reimpresiones respetan el XML original.

Para consultar la última boleta de un cobro individual en la instancia privada del piloto, abrir MariaDB según la [guía de Arch](PILOTO_ARCH_LINUX.md#consultar-el-piloto-privado-del-puerto-8010) y ejecutar esta consulta.

```sql
SELECT v.id AS venta, d.descripcion, d.cantidad, d.precio_unitario, d.importe
FROM tbl_ventas v
JOIN tbl_comprobante_ventas cv ON cv.id_venta = v.id
JOIN tbl_comprobante_detalles d ON d.id_comprobante = cv.id_comprobante
WHERE v.id = (
    SELECT MAX(c.id_venta) FROM tbl_comprobante_ventas c
    JOIN tbl_ventas t ON t.id = c.id_venta
    WHERE t.solicitud_directa_id IS NULL AND t.tipo_comprobante_solicitado = 3
)
ORDER BY d.id;
```
