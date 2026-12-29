# Compras y recepción

Desde **Mi sesión**, un administrador puede entrar en **Compras**, registrar un proveedor, crear o editar un borrador y confirmar su recepción. El proveedor es opcional. El tipo de sustento permite registrar una compra sin sustento y conservar su condición documental. Las bonificaciones se añaden como líneas separadas de las presentaciones pagadas.

El borrador calcula el importe de cada línea redondeando cantidad por costo a dos decimales y restando su descuento. La recepción usa las cantidades y factores guardados en el borrador, registra un movimiento por detalle o bonificación y actualiza el saldo. El almacén, la compra y los productos se bloquean durante el proceso. Si falla una línea, se revierte toda la recepción. Una segunda solicitud devuelve el resultado ya aplicado.

Al añadir un producto con el teclado, el ratón o un lector USB, el foco vuelve al buscador de productos. Desde un campo del detalle, **Enter** avanza por la misma columna en **Cantidad comprada**, **Subtotal sin IGV** y **Total de línea**. En la última fila, el foco permanece en el mismo campo. Los importes editados se recalculan al avanzar o al presionar **Enter** en la última fila.

Para productos sin descuentos ni bonificaciones, el último costo se calcula a partir del costo de las presentaciones de esa recepción dividido entre sus unidades base. Para un producto con descuentos o bonificaciones, se divide el importe neto de sus líneas pagadas entre sus unidades base pagadas y se redondea a cuatro decimales. Las bonificaciones entran a existencias. Si un producto solo figura como bonificación en esa recepción, conserva su costo previo y queda señalado en la auditoría. Los pagos a proveedores quedan fuera de este corte.

| Método | Ruta bajo `/api/v1` |
| --- | --- |
| GET | `/compras?page=1` |
| GET | `/compras/catalogos` |
| POST | `/compras/proveedores` |
| POST | `/compras` |
| GET/PUT | `/compras/{id}` |
| POST | `/compras/{id}/recepcion` |

Los borradores reciben costos y cantidades como cadenas decimales. La recepción exige `recepcion_confirmada: true`. Las escrituras requieren sesión de administrador y token CSRF.

La migración crea las tablas de compras y enlaza los movimientos con los detalles y las bonificaciones en una instalación nueva. En el esquema habitual se verificó la estructura importada de V3 y se registró la migración como aplicada. Evitar revertir ese lote porque la reversión intentaría eliminar las tablas preexistentes.
