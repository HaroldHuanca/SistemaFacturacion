# Catálogo de productos

Con una ficha existente abierta, un administrador puede ingresar por teclado o escanear un código de barras desconocido. El sistema prepara una ficha nueva con ese código y una sola presentación. Si el producto tiene una presentación activa que equivale a una unidad base, se usa como plantilla. **Guardar producto** crea un registro separado del original.

Desde `/acceso` entra en **Ver productos**. El catálogo admite búsqueda por descripción, nombre de la presentación, código interno o código de barras. Puedes escribir cualquier fragmento de un código, incluidos los últimos cuatro o seis dígitos y los ceros iniciales. Las sugerencias priorizan los códigos exactos y luego los que terminan en el texto escrito. Las sugerencias muestran el código que coincidió, la descripción, la presentación y el precio de venta. Los lectores USB buscan el código de barras exacto. Los vendedores pueden consultar el catálogo. Los administradores también pueden crear, editar, activar y desactivar productos y presentaciones. El último costo de compra se muestra al administrador y se actualiza desde compras.

Cada producto se registra en una categoría existente, con unidad base y afectación. La unidad base se mantiene después del alta para conservar el significado de saldos y movimientos. Cada presentación tiene precio y equivalencia en la unidad base. En la API se envían como cadenas decimales con hasta cuatro y tres decimales, respectivamente. Los identificadores de las presentaciones existentes se mantienen y el estado activo permite deshabilitarlas sin borrar referencias. Este corte no escribe existencias ni movimientos.

| Método | Ruta bajo `/api/v1` |
| --- | --- |
| GET | `/productos?q=&page=1` |
| GET | `/productos/catalogos` |
| GET | `/productos/{id}` |
| POST | `/productos` |
| PUT | `/productos/{id}` |

Las escrituras usan la sesión, permisos de administrador y CSRF. La actualización aplica los cambios indicados a las presentaciones existentes y permite añadir nuevas dentro de la misma transacción.

## Despliegue

La migración crea las cinco tablas del catálogo en una instalación nueva. En el esquema habitual se comprobó que las cinco tablas importadas de V3 coinciden con la migración en columnas, índices, claves foráneas, restricciones y catálogos de unidades y afectaciones. Se registró la migración en el lote 2, conservando los 1 077 productos. Evitar revertir ese lote en el esquema importado porque la reversión intentaría eliminar esas tablas.
