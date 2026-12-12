# Inventario y movimientos

Desde **Mi sesión** o **Productos**, abre **Inventario**. La pantalla muestra los saldos y mínimos de Tienda principal, destaca el stock bajo o negativo y permite buscar por descripción, código interno o código de barras. Selecciona un producto para consultar su historial paginado, con fecha, responsable, motivo y saldos anterior y posterior.

Los administradores pueden ingresar el saldo contado y su motivo. El primer saldo distinto de cero se registra como `INICIAL`; los siguientes cambios se registran como `AJUSTE`. El saldo y el movimiento se guardan en la misma transacción. Se permiten saldos negativos con advertencia. Las unidades fraccionables admiten tres decimales y las unidades enteras requieren cantidades enteras. Los mínimos cargados se consultan desde esta pantalla.

| Método | Ruta bajo `/api/v1` |
| --- | --- |
| GET | `/inventario?q=&almacen=1&page=1` |
| GET | `/inventario/{producto}?almacen=1&page=1` |
| POST | `/inventario/{producto}/ajustes` |

El ajuste recibe `almacen`, `cantidad` como cadena decimal, `motivo` y `ultimo_movimiento` de la ficha, que vale 0 cuando no hay movimientos. El servidor bloquea el almacén y el saldo durante la escritura. Si el movimiento más reciente cambió, responde 409 y se debe volver a abrir la ficha. Enviar de nuevo la misma ficha tras un ajuste confirmado tampoco genera otro movimiento.

## Migración

En instalaciones nuevas, el corte crea almacenes, tipos de movimiento, existencias y movimientos. Las tres referencias desde movimientos a ventas, compras y bonificaciones conservan sus columnas V3. Sus claves foráneas se añadirán en las migraciones que creen las tablas referenciadas. El esquema habitual importado de V3 ya incluye esas claves foráneas.

En el entorno habitual se comparó la estructura existente con la migración y se registró en el historial de Laravel, conservando las 1 077 existencias y los 1 077 movimientos de apertura. Evitar revertir ese lote, ya que la reversión intentaría eliminar tablas preexistentes. Los saldos cargados para desarrollo siguen requiriendo conciliación física antes del uso comercial.
