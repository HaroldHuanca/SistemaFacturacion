# Boletas y facturas locales

En **Ventas**, elige boleta o factura, una serie activa y el cliente. Al registrar la venta directa se guarda el pago en efectivo, se asigna el correlativo y se generan el XML UBL 2.1 y el PDF local. **Ventas** e **Historial de ventas** permiten abrir en A4 o 58 mm y descargar el XML. Ambos tamaños imprimen el mismo comprobante a partir de su XML guardado. El PDF indica que es una vista previa sin envío a SUNAT.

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

El servidor guarda los archivos bajo `storage/documentos/comprobantes` y verifica su tamaño y SHA-256 al descargarlos. Para pruebas automatizadas se puede configurar un directorio independiente con `COMPROBANTES_DIRECTORIO`. Respalda el directorio de documentos junto con la base de datos. Una interrupción antes del commit puede dejar archivos huérfanos sin enlace en la base. Conserva los archivos hasta reconciliar sus rutas contra los metadatos.

## Firma y alcance tributario

Sin certificado configurado se genera XML de revisión sin firma. Para probar firma local, guarda un PKCS#12 del emisor como `storage/certificates/<RUC>.p12`, con acceso restringido a la cuenta del servicio. Configura `COMPROBANTES_CERTIFICADO_RUC` y `COMPROBANTES_CERTIFICADO_CLAVE` en el entorno privado y recarga la configuración del servidor. Usa un certificado de pruebas para el piloto y verifica su titular antes de activar la firma. El usuario SOL se reserva para una futura integración de envío. [Certificado digital en SUNAT](https://cpe.sunat.gob.pe/informacion_general/certificados_digitales)

El corte genera documentos para nuevas ventas directas. La asociación, los detalles, el correlativo, el pago y el inventario quedan confirmados juntos. Los reintentos devuelven el mismo comprobante. El estado fiscal queda pendiente y el sistema conserva un solo vínculo original por venta.

Quedan para el siguiente corte la validación de las reglas específicas de SUNAT en homologación, el QR de la representación fiscal, el envío con su CDR y el tratamiento de los lotes del cierre de caja. Los comprobantes locales son para revisión interna. Los archivos UBL de ejemplo se validaron con el XSD de OASIS. [Guías y reglas vigentes de SUNAT](https://cpe.sunat.gob.pe/guias-y-manuales)
