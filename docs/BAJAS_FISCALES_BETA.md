# Bajas fiscales y notas de crédito

## Qué acción usar en caja

| Situación | Acción |
|---|---|
| Se generó por duplicado una factura y el ejemplar duplicado nunca se entregó ni se puso a disposición del cliente. | **Preparar baja Beta**. El sistema genera una **Comunicación de baja RA**. En el piloto, la factura debe tener aceptación previa en Beta. |
| Se generó por error una boleta y nunca se entregó ni se puso a disposición del cliente. | **Preparar baja Beta**. El sistema genera un **Resumen diario RC** con la boleta en estado **Anulado**. |
| El cliente recibió el comprobante y devuelve todos los productos o solo algunos. | **Devolución total** o **Devolución parcial**, según corresponda. El flujo registra la devolución y emite una nota de crédito. |
| El comprobante fue puesto a disposición y existe un error en los datos o en la operación. | Revisa con el contador el motivo de nota de crédito aplicable. Se considera otorgado desde que se entrega o se pone a disposición, aunque el cliente todavía no lo haya abierto. |

El trámite de baja también distingue las notas electrónicas vinculadas a facturas de las vinculadas a boletas. Consulta el estado y plazo antes de operar. Para pruebas, este piloto aplica el límite de siete días calendario desde el día siguiente a la fecha del documento. [Artículo 14 del SEE del Contribuyente](https://www.sunat.gob.pe/legislacion/superin/2019/114-2019.pdf#page=7) · [Otorgamiento de comprobantes](https://cpe.sunat.gob.pe/sistema_emision/see_contribuyente#see-contribuyente) · [Cambios comunicados por SUNAT](https://cpe.sunat.gob.pe/cambios-para-2027)

## Cómo probar

1. Aplica las migraciones y compila la web. Usa el [piloto de Beta](RESUMEN_DIARIO_BETA.md) y una cuenta administradora.
2. Prepara una factura ficticia con productos `PILOTO-` y receptor ficticio. Envíala desde **Historial de ventas** y comprueba su aceptación. Para probar una boleta pendiente, verifica que no haya un envío sin resolver.
3. En **Historial de ventas**, elige **Preparar baja Beta**, escribe el motivo y confirma que nunca se otorgó. Para una nota, abre **Ver notas de crédito** de la venta.
4. Revisa el XML y pulsa **Enviar baja a Beta**. Cuando se registre el ticket, pulsa **Consultar ticket de baja**. Descarga el CDR cuando esté disponible.

**Dado de baja** indica que Beta aceptó el lote. Si lo rechaza con un CDR, conserva el intento y prepara otra baja después de revisar el motivo. Si el resultado del envío es incierto, verifica qué ocurrió antes de repetirlo. Una baja en trámite bloquea una nueva baja o una nota de crédito sobre el mismo comprobante. La baja fiscal no devuelve dinero ni repone mercadería. Esta implementación opera con comprobantes ficticios en Beta.
