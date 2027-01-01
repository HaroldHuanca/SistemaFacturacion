# Decisiones técnicas

- En Mint, el autoinicio de la sesión gráfica inicia una unidad systemd de usuario para conservar el acceso local a USB y sonido. Se reutiliza tienda:iniciar con escucha local por defecto. Queda pendiente separar los procesos auxiliares del servidor de desarrollo para desplegar PHP-FPM.

- Al importar un PKCS#12 con cifrado antiguo se habilita el proveedor legacy solo para un proceso local de /usr/bin/php con la extensión OpenSSL integrada. El proceso recibe la contraseña y el archivo por entrada estándar y devuelve una copia cifrada con la misma contraseña. La aplicación verifica la copia con su configuración habitual antes de guardarla y conserva los controles de RUC, vigencia y clave privada. Los archivos compatibles se guardan sin conversión.
- La identidad del lector USB se calcula a partir del fabricante, modelo, interfaz y número de serie o puerto. Laravel reconoce las huellas anteriores anunciadas por el adaptador sin cambiar IDs ni relaciones. Tras reconectar, el adaptador abre únicamente equipos vinculados que tengan acceso en Linux. [Lectores USB](LECTORES_USB.md#reinicio-y-vínculos-anteriores).


- V3 es la referencia física. Cada corte añadirá solo sus migraciones, respetando ancho y signo de identificadores, precisión, claves y valores estables de catálogos. Las desviaciones requieren justificación y pruebas. La migración legacy se diseñará y ensayará en una copia separada, con conciliación de existencias y totales.
- El endpoint GET `/api/v1/health` ejecuta `SELECT 1`. Devuelve 200 y `status: ok` al conectar, o 503 y `status: unavailable` ante un fallo PDO. La portada es pública, sin estado de sesión, y muestra el estado y un botón de reintento. Para autenticación o cifrado deberá configurarse `APP_KEY`.
- Las pruebas HTTP usan SQLite en memoria con valores forzados para entorno, driver, base y URL. Las pruebas de transacciones, procedimientos, restricciones y concurrencia requieren el motor objetivo en una instancia aislada. Introducir pruebas por corte de API, validaciones, idempotencia y flujos de interfaz.
- Cantidades e importes entrarán como decimales exactos y se validarán antes de la conversión SQL. Se usará modo estricto, zona de conexión `-05:00` y `America/Lima` en PHP. La capa transaccional reintentará errores transitorios identificados con la misma clave de solicitud y límites explícitos.
- Acceso usa el guard web de Laravel, sesión de archivos y CSRF. Los roles se toman de V3 y el servidor verifica cuenta activa y rol en las rutas protegidas. El acceso para Android se definirá en su propio corte. [Contrato y configuración](ACCESO_WEB.md).
- La carga inicial conserva los IDs de productos y categorías, la etiqueta histórica como nombre de presentación, los códigos originales y los precios. Todos los productos importados usan `NIU` con factor 1. `KGM` y `LTR` conservan su configuración fraccionable. Se copió el costo histórico y se dejó la fecha de última compra vacía. Los saldos sintéticos se registraron con movimientos `INICIAL`. `NO TRIBUTA` se trasladó a `POR_REVISAR`.
- El corte de productos permite consulta a usuarios activos y reserva escritura y consulta del costo al administrador. La unidad base se fija al alta para preservar los saldos y el historial. Las presentaciones se desactivan conservando identidad y referencias. [Productos](PRODUCTOS.md).
- El ajuste de inventario usa el último movimiento como versión, bloquea la ubicación y el saldo, y calcula diferencias en milésimas enteras. El esquema incremental difiere las FK hacia los módulos de ventas y compras hasta disponer de sus tablas. [Inventario](INVENTARIO.md).
- La venta individual web usa una caja lógica de Tienda principal y el procedimiento V3 en una conexión sin transacción Laravel. Los reintentos conservan el UUID de la petición. [Ventas individuales](VENTAS_INDIVIDUALES.md).
- El alta individual descuenta stock y queda pendiente de cobro. La confirmación posterior bloquea la venta, guarda un pago único y audita al usuario que verificó el efectivo. El estado de cobro se deriva de pagos vigentes. [Ventas individuales](VENTAS_INDIVIDUALES.md).
- La anulación individual por administrador exige la devolución total del efectivo. Los cambios comerciales, el reverso vinculado de inventario, el estado del pago y la auditoría se guardan en la misma transacción.
- Las devoluciones sobre comprobantes aceptados tienen cabecera y líneas propias. Las reposiciones parciales se vinculan a los movimientos desde las líneas de devolución. La nota tipo 07 conserva el vínculo con el XML original y usa un correlativo independiente. Los importes se redondean sobre la cantidad acumulada para que varias devoluciones parciales concilien con el original. [Devoluciones](COMPROBANTES_LOCALES.md#devoluciones-y-correcciones-fiscales).
- La recepción de compras usa cantidades y factores del borrador y registra un movimiento por detalle o bonificación. Para productos con descuentos o bonificaciones, se divide el importe neto entre las unidades base pagadas. Cuando el producto solo fue bonificado, se conserva su costo previo. [Compras](COMPRAS.md).
- Los catálogos de terceros preservan vínculos históricos mediante desactivación. Un vendedor puede crear y consultar clientes activos. Editar clientes y administrar proveedores requiere el rol de administrador. La sugerencia de precio de venta deberá ser confirmada por el administrador. [Clientes y proveedores](CLIENTES_PROVEEDORES.md).
- El cobro de una selección agrega dos tablas técnicas a V3. `tbl_cobros_agrupados` identifica la confirmación con un UUID, su responsable y total. `tbl_cobro_ventas` vincula las cabeceras originales, con una única agrupación por venta. Los pagos mantienen su desglose V3 y se registran juntos en una transacción. El cierre fiscal podrá usar esta asociación para evaluar la operación completa. Una anulación por fila queda bloqueada en cobros con varias ventas hasta contar con un flujo de devolución de la operación completa.
- Las lecturas de hardware usan una cola persistente `tbl_lecturas_usb`, añadida a V3. El adaptador local identifica y captura solo lectores configurados. Una lectura queda vinculada al token de reserva vigente o a la bandeja de Ventas individuales. Una lectura reservada conserva su destino al vencer la reserva. Una lectura sin reserva permanece en la bandeja hasta que un vendedor la confirma. B001 y F001 se ofrecen como series temporales de demostración mientras no hay emisor configurado.
- La detección USB separa candidatos observados de lectores autorizados. `tbl_lectores_linux` vincula a `tbl_dispositivos` la huella de un dispositivo físico aprobado. El agente local refresca candidatos de udev, comprueba la identidad y abre evdev solo para lectores activos. Un teclado USB sin señales de lector requiere autorización local de su ruta y confirmación del administrador en la aplicación.
- Los registros históricos mantienen sus vínculos. Las capturas nuevas tienen cabecera opcional y el cobro se vincula a sus filas. El cierre por día y almacén crea cabeceras internas en revisión, sin duplicar stock o efectivo. Consultar [Plan de caja](PLAN_CAJA.md).
- El anunciador usa una caché privada de WAV por frase, locutora y versión del modelo (nombre, tamaño y fecha de modificación del modelo y su configuración). La clave SHA-256 excluye el producto y la venta. Dentro de un mismo proceso, las solicitudes simultáneas comparten la síntesis y cada venta conserva su reproducción. El archivo se publica mediante reemplazo atómico. La caché persiste sin caducidad automática.

## Caja móvil Android

El cliente Kotlin usa Retrofit con las sesiones de acceso existentes. Obtiene el token CSRF por API y mantiene las cookies en memoria. La cámara usa ZXing localmente y consulta solo códigos de barras exactos de presentaciones activas. Las altas y cobros conservan su UUID durante el reintento. El servidor aplica permisos, inventario y reglas de caja tanto a la web como a Android.

## Comprobantes generados en el servidor

Greenter genera UBL 2.1 y firma XML con PKCS#12 cuando está configurado. Dompdf genera la vista previa térmica. La aritmética se realiza con BigDecimal y se convierte a los tipos de Greenter en la serialización. Se conserva la numeración V3 con bloqueo de serie, una asignación por venta y archivos privados publicados antes del commit. Los documentos locales mantienen el estado fiscal pendiente. [Comprobantes locales](COMPROBANTES_LOCALES.md)

## Detalle consolidado al cobrar ventas individuales

Se conserva V3. Una cabecera en `tbl_ventas` agrupa las capturas de `tbl_venta_individual`. La vista `tbl_venta_detalles` sigue mostrando las capturas para conciliación. El detalle consolidado de la venta emitida se guarda una sola vez en `tbl_comprobante_detalles`, vinculado por `tbl_comprobante_ventas`. Cada grupo referencia su primera captura en orden de ID. Las demás conservan el mismo `id_venta` y sus relaciones con el cobro e inventario.

En cada boleta nueva de cobro se suman cantidades e importes ya redondeados de líneas con el mismo producto, presentación, factor, precio, afectación, tipo de operación y condiciones de descuento y valor referencial. Se usa la descripción de la primera captura. La base y el IGV se calculan sobre el importe agrupado. El historial cuenta los detalles emitidos. No se modifican ventas directas, cobros previos ni archivos históricos.

## Impresión térmica directa

El endpoint autenticado `POST /api/v1/comprobantes/{comprobante}/ticket` comparte la lectura y la comprobación de integridad del XML con la descarga de PDF. El servidor elige la cola de CUPS y el formato desde una preferencia privada que el administrador guarda desde **Impresoras**. La aplicación entrega los bytes al proceso local `lp` por entrada estándar y sin intérprete de comandos. La conversión a PC850 y el filtrado de controles mantienen separados los datos del comprobante de los comandos ESC/POS. CUPS administra los trabajos pendientes. Se devuelve HTTP 202 al aceptar el trabajo. El navegador puede consultar brevemente su estado mediante un enlace firmado vinculado al operador.

## Traslado de catálogos entre instalaciones

La transferencia de productos se ejecuta explícitamente con `tienda:copiar-catalogo`, separada de las migraciones de estructura. Las claves locales se reasignan en el destino y los saldos iniciales producen movimientos independientes. Las series de prueba mantienen su numeración local. En instalaciones con catálogo mixto se restringen también los envíos manuales de Beta a comprobantes con líneas exclusivamente de productos PILOTO-, manteniendo la confirmación del operador.

### Notas de crédito en el piloto Beta

El tipo 07 mantiene correlativos independientes por serie y emisor. El piloto usa BC01 para boletas y FC01 para facturas. El motivo 01 requiere anulación íntegra sin devoluciones anteriores. Los motivos 06 y 07 distinguen devolución total y por ítem. El envío manual requiere un original aceptado u observado en Beta con productos ficticios. Una respuesta incierta bloquea el reenvío. La descarga administrativa verifica la ruta del CDR y su SHA-256.

### Cantidad de las capturas pendientes

La edición bloquea el almacén y la captura en el mismo orden que el cobro. Conserva la salida original y registra cada diferencia como ajuste de inventario vinculado por auditoría. La anulación comprueba la suma de la salida y los ajustes para reponer la cantidad vigente. El cobro web envía el total confirmado para detectar cambios concurrentes dentro de la transacción.

### Resumen diario en SUNAT Beta

El esquema incremental añade `tbl_resumenes_diarios` y `tbl_resumen_detalles` sin cambiar las series de V3. La unicidad del correlativo es por emisor y día de referencia. La cabecera conserva el estado, ticket y huellas de los archivos. El detalle referencia los comprobantes del lote. Un envío individual y la generación de un resumen se excluyen mientras asignan el mismo comprobante. La respuesta de `sendSummary` solo registra el ticket. El estado final requiere el CDR validado por `getStatus`. [Operación del módulo](RESUMEN_DIARIO_BETA.md).

### Bajas fiscales en Beta

El registro de lotes fiscales se amplía con tipo, fecha del folio y motivo de baja. Toma el mismo circuito de firma, envío, ticket y CDR. El tipo RA numera por día de generación, mientras que el RC mantiene la fecha de referencia. La baja iniciada desde una venta registra un documento por lote y afecta el estado tributario de prueba. La confirmación del operador acredita que el comprobante no se otorgó. El cobro y los movimientos de inventario permanecen separados.

### Intento inmediato y reenvío de comprobantes

La cola Beta crea una entrada por comprobante firmado dentro de la transacción de emisión. El trabajador intenta el envío al confirmar la transacción. Un reenvío manual registra sus comprobantes y el resultado de cada intento para mostrar avance entre sesiones. Los rechazos y las respuestas inciertas requieren revisión. La cola de pruebas conserva la separación con producción.

### Configuración fiscal y corte a producción

El administrador guarda los datos del emisor por separado de la preparación de sus series. La preparación requiere una base de producción identificada explícitamente, el último B001 asignado en el sistema anterior y confirmación con la contraseña de la cuenta local. Los correlativos se aplican bajo bloqueo y nunca se disminuyen. El certificado se conserva en un disco privado y sus credenciales se cifran. La activación se mantiene bloqueada hasta integrar el transporte y el trabajador de producción.

## Boletas en producción y apertura provisional

La migración incremental añade a la configuración fiscal la fecha de activación del envío directo y el último correlativo RC del día del corte. La preparación de B001 no implica activar. Las boletas firmadas pendientes y los resúmenes existentes son la cola persistente. La transmisión requiere acción del administrador y la aceptación se determina por CDR. Se separan rutas, credenciales y archivos de producción y Beta. El alcance inicial es B001 por resumen diario. Las operaciones pendientes de otro emisor o sistema no se recrean.

La apertura provisional aplica únicamente a productos nuevos del importador con la opción explícita. El movimiento INICIAL identifica la estimación de 50 unidades y el mínimo es 10. El conteo físico se concilia por ajustes posteriores.

## Envío individual B001

Se agrega tbl_envios_boletas_produccion con una fila por comprobante, clave compartida con tbl_comprobantes, administrador, fecha, resultado, código, detalle y referencia con SHA-256 al CDR. El envío manual usa sendBill. Antes del transporte se reserva la boleta en estado POR_CONFIRMAR bajo el bloqueo de generación de RC. Un intento individual impide incluir la boleta en RC y viceversa. La respuesta incierta requiere conciliación, sin retransmisión automática.
