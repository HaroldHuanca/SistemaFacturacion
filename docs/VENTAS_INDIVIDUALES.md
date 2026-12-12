# Ventas individuales y cobro en efectivo

Abre **Ventas individuales** desde **Mi sesión**. Busca el producto, elige la presentación e indica la cantidad. El registro se refiere a una operación real de una sola línea. La fila se registra sin cabecera en `tbl_ventas` y nace **Pendiente de cobro** y el inventario se actualiza en ese momento, con advertencia si queda negativo.

Cuando recibas el dinero, selecciona **Confirmar cobro** y verifica el importe que muestra la confirmación. La venta cambia a **Cobrada**. Esta acción registra el pago completo y el usuario que lo confirmó. Repetir la acción devuelve el pago existente y conserva el saldo de inventario. Las ventas previamente pagadas mantienen su estado.

La lista muestra por defecto el día comercial de Lima y ordena por ID descendente. El selector de fecha permite encontrar y cobrar ventas pendientes de días anteriores. La opción de comprobante registra la solicitud del cliente. La emisión tributaria queda para su corte.

| Método | Ruta | Resultado |
| --- | --- | --- |
| GET | `/api/v1/ventas-individuales?fecha=AAAA-MM-DD&page=1` | Consulta paginada con estado de cobro |
| POST | `/api/v1/ventas-individuales` | Registra una venta pendiente o recupera el resultado de un reenvío |
| POST | `/api/v1/ventas-individuales/{id}/cobro` | Confirma el efectivo o devuelve el pago existente |
| POST | `/api/v1/ventas-individuales/{id}/anulacion` | Registra la anulación tras la devolución total del efectivo |

El alta recibe `presentacion`, `cantidad` como cadena decimal, `solicitud_id` como UUID v4 y `solicita_comprobante` opcional. El cobro recibe `efectivo_confirmado: true` y utiliza el ID de la línea que devuelve el alta. Laravel obtiene el usuario y la caja web del servidor. La confirmación bloquea la cabecera y guarda el pago junto con la auditoría.

Si se pierde la respuesta del alta, mantén abierta la pestaña y usa **Reintentar solicitud**. La interfaz conserva el UUID y los datos al recargar esa pestaña. Si se pierde la respuesta de cobro, actualiza el listado y, si el estado sigue pendiente, confirma sobre la misma venta.

La migración de cobros crea `sp_registrar_venta_individual_pendiente` y usa `tbl_auditoria` de V3. La caja web de Tienda principal está habilitada. En un entorno nuevo se habilita con `php artisan ventas:habilitar-caja-web`. El procedimiento original se conserva por compatibilidad histórica. Laravel llama al nuevo para las altas.

## Anulación total

Para una venta individual cobrada completamente en efectivo, el administrador puede usar **Anular** después de devolver el importe total. La operación requiere el motivo y marcar la confirmación de devolución. La API recibe `motivo` y `reembolso_confirmado: true`. El sistema registra la devolución. La entrega del efectivo la realiza el operador.

La transacción marca el pago como revertido, anula la cabecera y línea, repone la cantidad del movimiento original sobre el saldo actual y registra el responsable. Un reenvío devuelve el mismo reverso. Las ventas pendientes de cobro o con comprobante asociado quedan fuera de este flujo. Las devoluciones parciales, las operaciones con varias líneas, los lectores autónomos y la emisión fiscal quedan para incrementos posteriores.

## Pago recibido por selección

En web y Android, el vendedor verá las ventas individuales del día comercial con su estado de cobro. Al recibir dinero, seleccionará una o varias filas pendientes que correspondan a **una misma venta** y pulsará **Pago recibido**. El sistema mostrará el total de la selección. El registro confirmado persistirá qué filas pertenecen a esa operación, el importe y el vendedor que recibió el efectivo. Una fila puede quedar incluida en una sola operación de cobro. Las ventas a clientes distintos se confirman por separado aunque se atiendan en paralelo.

La API compartida volverá a verificar el estado de todas las filas y confirmará la selección completa en una transacción. Si otro vendedor ya cobró alguna fila, se rechazará toda la solicitud y se actualizará la lista antes de volver a seleccionar. El reenvío de la misma solicitud confirmada recuperará el resultado original. El cobro conserva los movimientos de inventario ya generados por el registro individual.

En web, después de confirmar la transacción el estado se refleja mediante consultas periódicas a la API. Al reconectar, los clientes consultarán la API para recuperar el estado persistido. El cierre diario usará las operaciones completas confirmadas para evaluar qué ventas pueden ir a la boleta consolidada de `clientehabitual`; la agrupación de caja y la consolidación fiscal son operaciones distintas.

El flujo está implementado en web. La aplicación Android todavía está pendiente.

Los cobros nuevos se guardan en caja antes del cierre. El módulo de [cierre de caja](PLAN_CAJA.md) vincula posteriormente las filas elegibles a sus cabeceras internas.
