# Boletas y facturas locales

En **Ventas**, elige boleta o factura, una serie activa y el cliente. Al registrar la venta directa se guarda el pago en efectivo, se asigna el correlativo y se guarda el XML UBL 2.1. **Ventas** e **Historial de ventas** permiten abrir en A4 o 58 mm y descargar el XML. Ambos tamaños imprimen el mismo comprobante a partir de su XML guardado. El PDF indica que es una vista previa sin envío a SUNAT.

- **Boleta**. Puede usarse el cliente habitual sin documento hasta S/ 700. Si el cliente pide identificarse o el importe supera S/ 700, selecciona su registro con documento. El tope interno inferior a S/ 200 corresponde a los lotes de cierre de caja. [Boleta electrónica en SUNAT](https://cpe.sunat.gob.pe/tipos_de_comprobantes/boleta)
- **Factura**. Selecciona un cliente con RUC de 11 dígitos. El XML modela una operación al contado. Confirma que tienes el efectivo en el diálogo **Registrar venta**. El historial conserva el cobro manual para las ventas antiguas que todavía lo requieren.
- **Afectaciones**. GRAVADO corresponde a 10 e IGV de 18 % incluido en el precio, EXONERADO a 20 e INAFECTO a 30. Ventas bloquea los productos pendientes de revisión tanto desde el buscador como si llegan por API. Las ventas individuales conservan su flujo de registro y revisión.
- **Impresión**. Abre **Ver e imprimir A4** para la impresora de hojas o **Ver e imprimir 58 mm** para la miniimpresora. En el visor PDF elige **Imprimir**, la impresora y el tamaño de papel correspondiente. Usa tamaño real si el controlador lo permite.

## Preparar el piloto

Desde una instalación actualizada, ejecuta con la base de pruebas configurada:

```sh
composer install
php artisan migrate
npm run build
php artisan tienda:iniciar
```

La migración crea las tablas de comprobantes que falten. Para realizar la prueba, verifica que el emisor de pruebas esté activo en `tbl_empresa` y que las series `B001` y `F001` pertenezcan a ese emisor en `tbl_series`. Los códigos del tipo son 3 para boleta y 1 para factura. El contador de una serie nueva parte de cero. Una serie existente conserva la numeración que ya registró.

## Directorio privado y copias de seguridad

La variable `COMPROBANTES_DIRECTORIO` del `.env` indica la ruta absoluta donde el servidor guarda XML, CDR y PDF históricos. Si queda vacía, el servidor usa `storage/documentos`. La base guarda rutas relativas a ese directorio y conserva las huellas SHA-256.

Para cambiar la ubicación, pausa la caja, copia el árbol completo conservando sus subcarpetas y permisos, actualiza `COMPROBANTES_DIRECTORIO` y ejecuta `php artisan config:clear`. Reinicia la aplicación y comprueba en el historial que los documentos se abren desde la nueva ubicación.

Una futura tarea de respaldo puede tomar esta variable como origen. La copia debe incluir el directorio completo y una copia de la base de datos del mismo punto de recuperación. Para restaurar, configura la variable con la nueva ubicación, conserva las rutas relativas y verifica los archivos con SHA-256. El directorio de comprobantes debe quedar fuera de la raíz pública del servidor y de Git.

## Firma y alcance tributario

Sin certificado configurado se genera XML de revisión sin firma. Para probar firma local, guarda un PKCS#12 del emisor como `storage/certificates/<RUC>.p12`, con acceso restringido a la cuenta del servicio. Configura `COMPROBANTES_CERTIFICADO_RUC` y `COMPROBANTES_CERTIFICADO_CLAVE` en el entorno privado y recarga la configuración del servidor. Usa un certificado de pruebas para el piloto y verifica su titular antes de activar la firma. El usuario SOL se reserva para una futura integración de envío. [Certificado digital en SUNAT](https://cpe.sunat.gob.pe/informacion_general/certificados_digitales)

El corte genera documentos para nuevas ventas directas. La asociación, los detalles, el correlativo, el pago y el inventario quedan confirmados juntos. Los reintentos devuelven el mismo comprobante. El estado fiscal queda pendiente y el sistema conserva un solo vínculo original por venta.

Quedan para el siguiente corte la validación de las reglas específicas de SUNAT en homologación, el QR de la representación fiscal, el envío con su CDR y el tratamiento de los lotes del cierre de caja. Los comprobantes locales son para revisión interna. Los archivos UBL de ejemplo se validaron con el XSD de OASIS. [Guías y reglas vigentes de SUNAT](https://cpe.sunat.gob.pe/guias-y-manuales)


## Organización y migración de archivos

La carpeta se organiza por entorno, RUC, año y mes de emisión, y número de comprobante. Por ejemplo, para la factura de un emisor ficticio:

```text
beta/20123456786/2026/12/F001-1/
  20123456786-01-F001-1.xml
  cdr/
    intento-2/
      R-20123456786-01-F001-1.zip
```

Las vistas previas fuera del piloto van bajo `local/`. Los nuevos comprobantes guardan el XML y, cuando llega, el CDR. Las vistas PDF en A4 y 58 mm se generan al abrirlas y pueden descargarse desde el navegador. Los PDF históricos siguen disponibles. Los hashes permanecen en la base de datos para la verificación de integridad.

Para migrar los archivos que ya existen, pausa la actividad de caja y completa cualquier envío Beta en curso. Ejecuta el siguiente comando desde la instalación que tiene acceso a la raíz privada de documentos:

```sh
php artisan comprobantes:migrar-archivos --base=tiendadb_piloto_limpio
```

Sustituye el nombre por el de la base conectada. La migración verifica el SHA-256, copia los archivos y actualiza en una transacción las rutas de cada comprobante y sus CDR Beta. Conserva las copias anteriores como respaldo. Si la huella difiere o el destino contiene otro archivo, revisa el comprobante indicado antes de repetir el comando. Al terminar, comprueba en el historial la apertura de ambos tamaños de PDF y la descarga del XML.

## Imprimir ticket en la caja

En el servidor Linux, agrega la impresora USB o de red en CUPS. Puedes comprobar que figura en el sistema con `lpstat -p`. En el sistema de facturación, inicia sesión como administrador y abre **Impresoras**. Elige una cola y guarda uno de estos formatos.

- **PDF A4** para una impresora de hojas.
- **PDF térmico de 58 mm o 80 mm** para una cola con controlador compatible. Ajusta en CUPS el ancho de papel correspondiente.
- **ESC/POS de 58 mm** para una impresora que admita los comandos ESC/POS y una cola que reciba datos sin convertir. El ticket usa 32 columnas y tabla PC850.

La elección se aplica a todos los usuarios web de esta instalación. Se guarda en `storage/app/private/impresion/ticket.json`. Una instalación que ya usaba `IMPRESORA_TICKET` conserva esa cola como opción inicial hasta guardar una elección desde **Impresoras**.

Pulsa **Imprimir ticket directamente** después de registrar una venta, al confirmar un cobro con boleta o desde **Historial de ventas**, incluidas las notas de crédito. El servidor verifica el XML y envía una copia a la cola elegida. Los enlaces PDF siguen disponibles para imprimir desde el navegador. [Impresión desde CUPS](https://www.openprinting.org/cups/doc/options.html)

Si CUPS informa que la impresora está desconectada o que la cola está pausada, la web muestra un aviso. Cuando CUPS detecta el problema después del envío, el aviso indica que el trabajo ya está en cola y podría imprimirse al recuperar la conexión. Antes de repetir consulta `lpstat -o`. Algunos controladores solo informan que aceptaron el trabajo, así que el sistema confirma la entrega a CUPS. Falta comprobar los estados y la impresión con los equipos físicos de la tienda.

## Devoluciones y correcciones fiscales

La devolución empieza en **Historial de ventas**, desde la boleta o factura original. Comercio, caja e inventario registran los hechos observados y el estado fiscal registra la respuesta de SUNAT. El XML firmado original, su serie, su correlativo y su CDR se conservan. Una devolución se fecha cuando ocurre y una nota se fecha cuando se emite.

En **Acciones**, **Anular operación** usa el motivo 01 y exige el reembolso íntegro sin devoluciones previas. Las cantidades deben equivaler a unidades base enteras cuando el producto es indivisible, incluso sin reposición. **Devolución total** cubre toda la operación cuando se devuelve todo lo vendido y se confirma el reembolso íntegro. **Devolución parcial** permite seleccionar productos y cantidades dentro del saldo disponible. Después de registrar la devolución, se muestra el folio de la nota y aparecen los enlaces **XML**, **Imprimir A4** e **Imprimir 58 mm**. Las notas anteriores siguen disponibles en el historial. Una venta de un solo producto puede tener varias unidades: devolver todas es una devolución total y devolver solo algunas es una devolución parcial.

En **Ventas individuales**, la acción **Quitar captura** queda para corregir una fila pendiente de cobro y sin comprobante. Una fila que ya pertenece a una boleta o factura se corrige desde el historial. El folio de una captura con comprobante abre el historial filtrado.

| Caso | Tratamiento previsto |
| --- | --- |
| Captura sin cobrar ni comprobante | Usar la anulación de ventas individuales y revertir la salida de inventario. Si hubo cobro, confirmar primero el reembolso total según el flujo vigente. |
| Comprobante generado y todavía sin envío ni entrega | Pausar la cola para esa operación. Si sigue siendo un documento de revisión local, registrar la cancelación o regenerar los datos según corresponda, conservando el historial y el folio asignado. Si ya se considera emitido, evaluar la baja conforme al canal aplicable. |
| Envío en curso o respuesta incierta | Registrar una devolución real si corresponde y dejar la acción tributaria pendiente hasta consultar el estado del envío. Una caída de red no confirma un rechazo. |
| Rechazo confirmado | Conservar la respuesta y corregir o reemitir según el código y el canal. Una corrección tributaria por sí sola no repone productos ni devuelve efectivo. |
| Devolución total posterior a una boleta o factura aceptada | Emitir nota de crédito tipo 07 con motivo 06, vinculada al comprobante original. Registrar el monto efectivamente devuelto y la condición de los bienes devueltos. |
| Devolución de algunos productos o unidades | Emitir nota de crédito con motivo 07 por ítem. Restar las cantidades e importes ya devueltos para determinar el saldo disponible. Usar los datos fiscales de la línea original. |
| Anulación de la operación ya documentada | Evaluar el motivo 01 cuando corresponda. Si el documento fue generado pero no otorgado, la comunicación de baja depende del estado, canal y plazo aplicables. |
| Receptor equivocado o descripción errada | Tratar como corrección fiscal con el motivo aplicable del catálogo 09. El error en el RUC puede requerir emitir un nuevo comprobante al receptor correcto. Mantener inventario y pago si la operación comercial sigue vigente. |
| Descuento posterior sin retorno de mercadería | Registrar el ajuste de importe y el motivo tributario. El saldo de existencias se conserva. |

El operador selecciona un motivo en el formulario. Puede escribir uno distinto al elegir **Otro motivo**. También confirma el importe de efectivo entregado al registrar la devolución. Si el producto regresa en condiciones de venta, se registra la entrada de la cantidad devuelta. Si está vencido, dañado o no vuelve físicamente, no se suma al stock disponible. Una devolución posterior a un cierre se registra en el día en que ocurre, vinculada a la venta original.

La migración agrega `tbl_devoluciones` para el reembolso confirmado, el pago original, el usuario y los dos comprobantes, y `tbl_devolucion_detalles` para las cantidades, importes y movimientos de reposición por línea. Reutiliza `tbl_comprobantes.id_comprobante_referencia`, `tbl_comprobante_detalles` y `tbl_series` para el documento tipo 07, su folio y sus archivos propios.

### Configuración de las notas de crédito

Ejecuta `php artisan migrate` sobre la base del entorno que vas a usar. En el piloto, configura una serie activa tipo `7` que empiece por `B` y otra que empiece por `F` para la misma empresa que emite los originales. Por ejemplo, usa `BC01` y `FC01` si aún no hay series de notas para el emisor. Confirma con el contador qué series corresponden antes de configurar producción. Evita activar dos series de notas con el mismo prefijo para un emisor.

El flujo está disponible para un administrador cuando el original tiene aceptación registrada. En Beta se usa el resultado del envío de prueba. La nota se genera localmente y queda pendiente de envío. Cuando está configurado el certificado del emisor se genera también el XML firmado. Los PDF se generan al abrir los enlaces de impresión y el ticket de 58 mm admite la cola térmica configurada.

La tabla anterior también describe casos pendientes. En **Ver notas de crédito**, confirma que los datos son ficticios para enviar manualmente la nota a Beta. Consulta la respuesta y usa **Descargar CDR** cuando esté disponible. Antes de producción, valida con el contador el canal de emisión, las series de las notas, los plazos aplicables y la vigencia de los cambios de 2027. [Catálogo SUNAT de notas de crédito](https://www.sunat.gob.pe/legislacion/superin/2020/anexo3-193-2020.pdf) · [Nota de crédito y comunicación de baja](https://cpe.sunat.gob.pe/tipos_de_comprobantes/nota_de_credito) · [Cambios SUNAT para 2027](https://cpe.sunat.gob.pe/cambios-para-2027)

### Consulta de notas de crédito

En **Historial de ventas**, la columna **Comprobante** muestra la serie y el correlativo del documento emitido. En **Anular operación**, selecciona venta duplicada, cancelación por el cliente, registro por error u **Otro motivo** para escribir el detalle. Todas estas opciones conservan el código 01.

Como administrador, abre **Notas de crédito** en el menú de ventas. Busca por serie o folio completo de la nota o del comprobante original. Pulsa cada folio para abrir su PDF. La fila muestra el importe reembolsado, el motivo y la última respuesta de Beta. El CDR se descarga cuando está disponible en Beta.

Para comprobar cuándo solicitar la baja de un documento sin otorgar y cuándo emitir una nota de crédito desde **Historial de ventas**, consulta la [guía de bajas fiscales](BAJAS_FISCALES_BETA.md).
