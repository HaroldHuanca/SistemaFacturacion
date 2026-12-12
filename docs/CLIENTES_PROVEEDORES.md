# Clientes y proveedores

Desde **Mi sesión** se accede a ambos catálogos. Se puede buscar por nombre o documento. Los vendedores pueden registrar y consultar clientes activos. El administrador también puede editar y activar o desactivar clientes, y gestionar proveedores. La desactivación conserva los vínculos históricos que ya existen. Los proveedores activos se ofrecen en Compras y el registro desde esa pantalla usa las mismas validaciones.

El nombre es obligatorio. El documento se guarda como texto para preservar sus ceros iniciales. El número es obligatorio para DNI, RUC y CE, y queda vacío cuando se selecciona **Sin documento**. La combinación tipo y número es única dentro de cada catálogo. Teléfono y dirección son opcionales. Los vendedores consultan nombres y documentos de clientes activos. Los administradores pueden consultar los datos de contacto.

| Método | Ruta bajo `/api/v1` |
| --- | --- |
| GET | `/tipos-documento` |
| GET/POST | `/clientes` |
| PUT | `/clientes/{id}` |
| GET/POST | `/proveedores` |
| PUT | `/proveedores/{id}` |

Se reutilizaron `tbl_clientes`, `tbl_proveedores` y `tbl_tipos_documento` del diseño V3. Las migraciones de ventas y compras ya crean estas tablas para instalaciones nuevas. La API usa sesiones y CSRF.

## Dependencias de los siguientes cortes

- `tbl_ventas` ya funciona como cabecera comercial. El registro individual actual crea una cabecera por operación de una línea. Falta implementar el cierre por selección de filas con **Pago recibido** y asignar el cliente a la operación cuando corresponda. La cabecera se vincula con su boleta o factura mediante `tbl_comprobante_ventas`.
- `tbl_compras` ya guarda adquisiciones a proveedores, borradores y recepciones. La recepción repone stock y actualiza el costo de compra. Queda por implementar la sugerencia de precio de venta con un margen aprobado por el administrador, y acordar la fórmula, el porcentaje y el redondeo.
- En el cierre diario de caja se revisarán todas las ventas del día. Las operaciones elegibles de consumidores finales sin identificar se vincularán al comprobante mediante `tbl_comprobante_ventas`. `clientehabitual` es la etiqueta interna para esos compradores. El cierre conservará las ventas, cobros y movimientos originales. Cada venta a un cliente debe quedar delimitada para evaluar la operación completa.
- Queda por implementar la emisión, con empresa y series, comprobantes y sus líneas, vínculos a ventas, cola de envío y seguimiento de respuestas. Si el canal de emisión requiere enviar resúmenes diarios, modelar su agrupación y estado de envío.

[Reglamento de Comprobantes de Pago, artículo 15](https://www.sunat.gob.pe/legislacion/comprob/regla/capituloIV.pdf) · [Boleta electrónica y resumen diario](https://cpe.sunat.gob.pe/tipos_de_comprobantes/boleta)


## Consolidación al cierre de caja

El propietario definió **menos de S/ 200** como tope interno de las agrupaciones que desea revisar al cierre. Se propone aplicarlo a los lotes de revisión. Antes de trasladar ese tope a comprobantes separados, validar la modalidad de emisión, ya que el artículo 15 describe una boleta de fin de día por el total de las operaciones elegibles.

Se pueden evaluar para la consolidación las operaciones completas con consumidores finales de hasta S/ 5 por las que no se emitió comprobante individual. Las operaciones que requieren comprobante propio y las ya documentadas quedan fuera del conjunto consolidable. El cierre y la emisión fiscal conservan los IDs de las operaciones originales para evitar duplicar el cobro y el descuento de inventario.
