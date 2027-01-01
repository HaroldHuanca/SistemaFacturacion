# Configuración fiscal

Abre **Configuración fiscal** con una cuenta administradora. Para guardar datos usa el navegador en la PC del servidor mediante localhost o una conexión HTTPS. Cada cambio pide la contraseña de la cuenta local que está usando la pantalla.

1. **Datos del emisor.** Guarda el RUC, razón social, domicilio, ubigeo, código de establecimiento y régimen. Cuando hay un único emisor activo, se precargan sus datos en una ficha nueva. Confirma el código de establecimiento si se había asignado el valor predeterminado `0000`. Guarda la ficha antes de continuar. El borrador se aplica al preparar las series.
2. **Certificado y acceso a SUNAT.** En la base de producción, carga el PKCS#12 del emisor y su contraseña, y guarda el usuario secundario SOL. Se comprueba el RUC del titular, la vigencia y la presencia de la clave privada. La pantalla indica que las credenciales se guardaron. La vigencia del registro en SOL y los permisos del usuario todavía se comprueban con SUNAT.
3. **Series.** Al concluir la emisión del sistema anterior, concilia el último `B001` asignado, incluidos los pendientes de envío. Revisa también si se usó `F001`. En la pantalla, ingresa el último `B001`, revisa los siguientes folios y pulsa **Preparar producción**. En una base sin facturas, se prepara `F001-1`. Una serie con historial conserva su correlatividad.
4. **Activación de B001.** Verifica en SOL que el emisor puede operar por SEE del contribuyente directo, que el certificado está registrado y que el usuario secundario tiene permisos. El usuario se guarda sin prefijo RUC. Si corresponde OSE, no actives el envío directo. Revisa la siguiente boleta B001, los documentos pendientes en Facturador y el último correlativo de resumen RC de hoy. Introduce 0 únicamente si no hubo RC hoy. Tras confirmar estos datos, activa con tu contraseña de administrador. Este paso no transmite documentos.

## Enviar una boleta individual

1. Activa la producción una vez verificados el canal y la numeración. Si hoy no hubo resúmenes previos, usa 0 para RC. En Ventas registra una sola operación real de hoy que todavía no tenga folio ni registro. Confirma el efectivo recibido. Revisa el XML, los datos del cliente, los productos y el importe.
2. En Historial de ventas selecciona el folio B001 y pulsa **Enviar individual a SUNAT**. La transmisión se confirma para ese folio. El sistema admite el envío individual manual el mismo día de emisión. No firmes un resumen que incluya esa boleta.
3. Consulta **Ver respuesta SUNAT**. Revisa código, descripción y notas. **Descargar CDR** conserva la constancia original en ZIP. Una aceptación con observaciones requiere revisión. En caso de rechazo, error SOAP o resultado incierto, concilia en SUNAT antes de cualquier corrección. No registres la venta nuevamente.
4. Cada intento individual reserva el documento y lo excluye de los resúmenes. En caso de respuesta incierta no se reenvía automáticamente. La conciliación de incidencias requiere intervención técnica.

Consulta la [RS 114-2019/SUNAT](https://www.sunat.gob.pe/legislacion/superin/2019/114-2019.pdf) y el [anexo técnico de sendBill](https://www.sunat.gob.pe/legislacion/superin/2019/anexo-244-2019.pdf).

## Enviar boletas por resumen diario

1. En Ventas registra una vez cada operación real sin folio previo, con sus productos y datos del cliente. La venta directa registra el efectivo recibido, descuenta existencias y firma el XML. Comprueba los precios y el efectivo antes de confirmar. Si existe un folio previo o un cobro registrado, concilia antes de continuar. No se admite retrofechar la emisión.
2. En Ventas → Resúmenes diarios verifica el encabezado SUNAT Producción. Elige la fecha de emisión y pulsa **Firmar resumen**. Se agrupan hasta 500 boletas pendientes de un solo día. Descarga el XML y verifica folios e importes.
3. Pulsa **Enviar a SUNAT Producción** y confirma. La transmisión requiere internet. **Consultar ticket** permite recuperar el CDR. El ticket solo acredita recepción del lote. Verifica el resultado y descarga el CDR. Revisa las observaciones y el historial de cada boleta. Repite el proceso si quedan documentos pendientes.
4. Si falta el ticket tras un intento, comprueba el estado con SUNAT antes de cualquier reenvío. Si el CDR confirma rechazo, conserva el lote, revisa el motivo y resuelve la causa antes de generar otro resumen. No vuelvas a registrar la venta.
5. Revisa diariamente todas las fechas pendientes. SUNAT indica envío el día de emisión o hasta el séptimo día calendario siguiente. Este plazo del resumen no autoriza diferir la emisión original. Conserva las boletas del sistema anterior en su canal y evita que ambos sistemas asignen folios simultáneamente.

El envío es manual. Se admite B001 individual o por resumen, con XML firmado y archivos en el directorio privado de producción. Facturas, notas, bajas y uso de OSE quedan pendientes. PDF y ticket siguen siendo vistas previas. Quedan pendientes la representación impresa definitiva, el mecanismo de consulta del adquirente y la validación con CDR real.

Referencias oficiales de SUNAT sobre [boletas del SEE del contribuyente](https://cpe.sunat.gob.pe/tipos_de_comprobantes/boleta) y [receptor de producción](https://cpe.sunat.gob.pe/comunicados).

## Ajustes del servidor

- Ejecuta `php artisan migrate` y `npm run build`.
- En el entorno privado indica la base operativa exacta en `SUNAT_PRODUCCION_BASE`. Usa una base separada del piloto y de Beta. La preparación de series y la carga de secretos requieren esa coincidencia.
- `SUNAT_FECHA_INICIO_PRODUCCION` usa `2027-01-01` por defecto. La preparación de series se habilita a partir de esa fecha de Lima.
- Los certificados se conservan fuera de la raíz web, en `storage/certificates/produccion`. Su contraseña y las credenciales SOL se cifran con la clave de la aplicación. Protege esa clave y el respaldo privado del certificado junto con el respaldo de la base. La bitácora registra el administrador, la acción y los correlativos, omitiendo credenciales y claves.
- La emisión en la base de producción queda bloqueada hasta confirmar la activación de B001. Los pilotos y sus datos conservan su propio flujo de prueba.

## Cargar el catálogo filtrado de producción

En la base operativa nueva, aplica las migraciones y confirma que `DB_DATABASE` y `SUNAT_PRODUCCION_BASE` identifican el mismo destino de producción. Copia `bdtienda_filtrada.sql` en `legacy/` de forma privada. El archivo contiene información comercial y está excluido de Git.

Ejecuta primero una vista previa, sustituyendo `tienda_operativa` por el nombre que corresponda.

```bash
php artisan tienda:importar-catalogo-produccion --base=tienda_operativa
```

Si el resumen coincide con el respaldo, ejecuta la misma orden con `--aplicar`. La carga usa una transacción y conserva los registros coincidentes cuando se repite. Si un identificador existente apunta a otro producto o sus datos difieren, se revierte la carga. Para validar el importador con un catálogo ficticio, utiliza una base aislada `tienda_prueba_catalogo` y la opción `--validacion`.

- `tributacion=0` corresponde a **POR_REVISAR** aunque `exonerado` sea verdadero. Con `tributacion=1`, `exonerado=1` corresponde a **EXONERADO** y `exonerado=0` a **GRAVADO**.
- Los identificadores numéricos quedan como códigos de barras, con sus ceros iniciales. Los alfanuméricos quedan como códigos internos. La unidad de control es `NIU` y la etiqueta anterior se conserva como presentación con factor uno. Las categorías con el mismo nombre se comparten.
- Las existencias, los mínimos y los movimientos se tratan en la apertura de inventario. El respaldo incluye saldos negativos y una marca de inventario cuyo alcance debe confirmarse. Tampoco se trasladan ventas, compras, terceros, series ni comprobantes mediante este comando.


### Apertura provisional

La opción `--apertura-provisional` junto con `--aplicar` crea saldo 50 y mínimo 10 solo al importar productos nuevos. Se necesita un único administrador activo para atribuir los movimientos de apertura. El saldo es estimado. Usa ajustes de inventario para registrar las diferencias del conteo físico. La repetición preserva saldos y movimientos existentes.
