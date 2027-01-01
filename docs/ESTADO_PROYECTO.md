# Estado del proyecto

**Arranque en Mint.** Disponibles la [guía de producción](../LANZAR_PRODUCCION.md), las plantillas de inicio y el icono de Caja. Pendiente verificar el reinicio con periféricos físicos y la conectividad de las terminales en la PC operativa.

**Producción B001.** Disponible el envío individual de hoy desde Historial con confirmación por folio. En pruebas aisladas con respuestas simuladas se verificaron aceptación, notas múltiples, rechazo, error SOAP, CDR ajeno, bloqueo de duplicados y exclusión con RC. [Envío individual](CONFIGURACION_FISCAL.md#enviar-una-boleta-individual). Migración de activación aplicada. Catálogo cargado con saldo provisional de 50 y mínimo 10 y un movimiento inicial por producto. Pendientes el conteo físico, la clasificación de productos por revisar, la confirmación del canal y correlativos por el administrador y la comprobación del primer CDR real. Se validaron en MariaDB aislada la firma y el ciclo de resúmenes con HTTP simulado, incluidos el rechazo, CDR ajeno e intento sin ticket. [Procedimiento](CONFIGURACION_FISCAL.md#enviar-boletas-por-resumen-diario).

**Configuración fiscal.** La confirmación usa la contraseña de inicio de sesión de la aplicación y conserva los espacios iniciales y finales. Al subir el certificado, un diálogo muestra la fecha de vencimiento o el error devuelto por el servidor. La lectura de PKCS#12 distingue errores de integridad, estructura, cifrado y clave privada sin exponer los mensajes internos de OpenSSL. Si OpenSSL rechaza el cifrado antiguo, el servidor intenta convertir el archivo en un proceso local aislado. Se verificaron la identidad, el cifrado AES-256 y los casos de error con archivos ficticios mediante `php tests/Unit/verificar_pkcs12.php`. Carga confirmada desde el navegador del servidor. La pantalla de administración registra el emisor, guarda el certificado y las credenciales SOL en privado, y prepara B001 y F001 desde la fecha de corte. La activación explícita habilita B001 por resumen diario. [Configuración fiscal](CONFIGURACION_FISCAL.md).

**Cola fiscal Beta.** Envía una vez en segundo plano los XML firmados de boletas, facturas y notas de crédito ficticias. Historial de ventas ofrece **Reenviar pendientes** con avance persistente. El encabezado muestra el contador y alerta a las 22:00 o al abrir caja con fallos anteriores. Queda pendiente validar en una sesión piloto con Beta habilitado y definir la conexión de producción. [Cola fiscal](PREPARAR_EMISOR_SUNAT_BETA.md#cola-y-aviso-al-cierre)

**Bajas fiscales en Beta.** Historial de ventas prepara RA para facturas y RC con estado Anulado para boletas, incluidos los tipos de nota vinculados. Permite revisar el XML, enviar, consultar el ticket y descargar el CDR. Se aplicó la migración de bajas en la base local y en el piloto. Queda probar la respuesta remota de Beta para ambas variantes. [Guía de bajas](BAJAS_FISCALES_BETA.md).

**Piloto de resúmenes del 27/12/2026.** Beta rechazó `RC-20261227-1` con el código 2992 por falta de la tasa del tributo 1000. Se corrigió el XML y se conservó el intento original. El piloto tiene `RC-20261227-2` firmado y pendiente de envío. La consulta del ticket incluido en el rechazo devolvió 0127.


**Resumen diario en SUNAT Beta.** El administrador genera lotes RC desde **Ventas → Resúmenes diarios** y puede enviarlos, consultar el ticket y descargar el CDR. Se aplicó la migración incremental en la base local y se preparó un piloto independiente en el puerto 8012. En MariaDB se verificaron el registro de la boleta ficticia, la generación, la firma del XML, el ZIP y el estado en Historial. El transporte SOAP y el CDR se probaron con respuestas simuladas. Queda validar la aceptación remota de Beta. [Resumen diario](RESUMEN_DIARIO_BETA.md).

**Ventas individuales web.** Las capturas comienzan en 1.00. Se pueden editar cantidades pendientes y seleccionar las capturas de hoy entre páginas. Se verificó el flujo en MariaDB aislada. Queda la prueba visual en caja. [Guía](VENTAS_INDIVIDUALES.md).

**Lectores USB.** El gestor muestra una fila por lector conectado y conserva los vínculos sin detección en una sección desplegable. Las pruebas cubren la recuperación de vínculos anteriores al reiniciar. Queda probar la captura del f219 tras reiniciar la caja en el equipo físico. [Lectores USB](LECTORES_USB.md#reinicio-y-vínculos-anteriores).

El módulo **Impresoras** permite al administrador elegir una cola de CUPS y guardar el formato de impresión directa. La caja muestra avisos ante fallos de cola y estados que informa el controlador. Queda pendiente probar la impresora física. [Impresión](COMPROBANTES_LOCALES.md#imprimir-ticket-en-la-caja).

Los buscadores de productos de Ventas individuales, Ventas, Compras, Productos, Inventario y Android muestran el código, la descripción, la presentación y el precio. La búsqueda por teclado admite fragmentos de código, incluidos los últimos cuatro o seis dígitos y las lecturas USB o de cámara conservan la coincidencia exacta.

Android incluye búsqueda de caja en la LAN, configuración manual de respaldo, visibilidad de la contraseña y cuenta atrás según los intentos de la sesión. El APK de prueba es la versión 0.1.3. Queda por verificar el descubrimiento con un teléfono físico en la red de la tienda. [Android](ANDROID_CAJA.md).

La interfaz web unifica las acciones con iconos Lucide, nombres accesibles y ayuda al pasar el cursor o enfocar con el teclado. El historial y las ventas individuales muestran las filas como fichas en pantallas estrechas para tener los importes y las acciones a la vista.

Historial de ventas permite registrar devoluciones totales y parciales sobre boletas y facturas aceptadas. Registra el efectivo devuelto, repone las unidades aptas para venta y genera una nota de crédito XML con impresión A4 y 58 mm. Para el piloto se requiere aplicar la migración y configurar las series de notas. El historial permite anular la operación completa, enviar notas a Beta y descargar su CDR. En el piloto ficticio, Beta aceptó BC01-1 por devolución parcial de B001-2 y FC01-1 por devolución total de F001-1. También consta la aceptación de BC01-2 por anulación de B001-4 (01). El historial muestra el folio y la pantalla Notas de crédito permite buscar por serie o folio de ambos documentos. Queda pendiente revisar el canal de producción. [Devoluciones y correcciones fiscales](COMPROBANTES_LOCALES.md#devoluciones-y-correcciones-fiscales).

El buscador de caja admite la ñ. Los administradores pueden anular capturas pendientes y devolver el importe completo de cobros individuales o conjuntos antes del cierre. [Ventas individuales](VENTAS_INDIVIDUALES.md).

**Validación en desarrollo.** Se aplicó la migración de ventas directas a la base local. En MariaDB aislada se probaron por HTTP dos lectores simulados, el registro manual y la señal que evita duplicar el tono de error. Piper generó los audios de precio, cantidad y dos voces en una caché temporal. Pasaron 26 pruebas de Laravel, cuatro pruebas de Python y la compilación web. Quedan pendientes la medición desde el escaneo físico y la comparación del volumen en la PC de caja.

**Voz de caja (17/12/2026).** El anunciador guarda los precios al primer uso y reutiliza los audios en ventas individuales. Queda pendiente medir la latencia completa en caja.

**Lectores USB (17/12/2026).** Ventas individuales comparte el aviso «Producto no encontrado» y el sonido de error entre teclado y lector USB. El aviso usa un WAV estéreo normalizado y el navegador lo reproduce al 100 % cuando el sonido está habilitado.

**Actualización del piloto de Arch (17/12/2026).** Se aplicó la migración de ventas directas y se recompiló la interfaz. Pasaron 25 pruebas en SQLite con 273 aserciones. Se verificaron salud y acceso HTTP con `bash storage/app/private/piloto-arch/iniciar.sh --sin-lectores --sin-voz`. Este lanzador privado de la PC inicia MariaDB y habilita PDO MySQL. Después se instaló el asistente y se verificó la recepción de lecturas de un escáner. Falta validar ambos equipos juntos.

**Validación del incremento.** Pasaron 26 pruebas de Laravel con 284 aserciones, cuatro pruebas Python de la caché y la compilación de la interfaz. En una medición con Daniela y un importe ficticio de S/ 2,50, la síntesis tardó 2235 ms y recuperar el WAV tardó 0,296 ms. La medición excluye la detección de la venta y la reproducción. Falta comparar el volumen físico por teclado y USB.

## Antecedentes

Disponible la carga del catálogo histórico a la base aislada del piloto. Importa productos y terceros desde el respaldo privado y conserva el inventario ya probado. [Importación del catálogo histórico](IMPORTAR_CATALOGO_PILOTO.md).

**Venta directa operativa.** La pantalla registra cabecera, detalles y salidas de inventario con una sola transacción. El efectivo se confirma en el historial. Aplica la migración de ventas directas antes de arrancar. [Interfaz de caja](INTERFAZ_CAJA.md).

Lectores USB permite autorizar cada equipo en el escritorio de Linux y probar su lectura antes de activarlo. Instalar una vez el asistente local de Polkit en la PC de caja. [Lectores USB](LECTORES_USB.md).

El gestor de lectores admite alta y reemplazo con una lectura de prueba en puertos USB preparados una vez. Queda pendiente probar el lector por cable y el receptor inalámbrico en el local. [Lectores USB](LECTORES_USB.md).

**Piloto local en Arch Linux verificado.** Se configuró una instancia de MariaDB dedicada a `tienda_piloto`, con socket privado y cuentas separadas para migraciones y aplicación. Se aplicaron las 11 migraciones, se creó un administrador de prueba y se cargaron cinco productos ficticios. La compilación de TypeScript y Vite fue satisfactoria. La suite aislada en SQLite pasó 25 pruebas con 251 aserciones. Por HTTP se verificaron salud, acceso, recursos compilados, inicio de sesión, pantalla de caja y los precios de las dos presentaciones de agua de 600 ml.

Se generaron las tres muestras de Piper. Queda pendiente la prueba física del lector f219, que no apareció en la enumeración de dispositivos de esta sesión. El siguiente paso del piloto es registrar y cobrar un paquete de agua desde el navegador y comprobar que el saldo cambia de 100 a 94 al registrar la venta y se conserva en 94 al cobrar.

Está disponible la [guía del piloto para Arch Linux](PILOTO_ARCH_LINUX.md), con instalación de paquetes, MariaDB por socket local y verificación de caja, lector y voz.

Ventas individuales permite elegir la presentación directamente en las sugerencias de búsqueda. El catálogo ficticio incluye agua de 600 ml unitaria y por paquete. La guía de Mint recoge la instalación desde cero y los diagnósticos del piloto. [Guía del piloto](PILOTO_LINUX_MINT.md).

El registro de lectores USB busca el almacén principal activo y asigna el operador y el permiso al dispositivo. La prueba de registro cubre lectores permitidos y teclados inactivos. Queda pendiente comprobar la captura física del f219 con permiso de lectura en Linux.

El [informe del piloto](INFORME_PILOTO_LINUX_MINT.md) detalla las correcciones locales y los pasos pendientes para validar una instalación desde cero. La [guía del piloto en Linux Mint](PILOTO_LINUX_MINT.md) incluye la instalación desde un clon limpio y la carga del catálogo ficticio en una base aislada.

La caja emite un aviso cuando el producto no se encuentra. Se pueden registrar voces Piper locales adicionales desde un archivo de configuración. [Interfaz de caja](INTERFAZ_CAJA.md).

El encabezado permite probar las voces locales y un administrador puede elegir la voz de toda la caja. Los anuncios nuevos pueden sonar simultáneamente. [Interfaz de caja](INTERFAZ_CAJA.md).

La voz de caja usa la voz femenina Daniela de Piper, con acento rioplatense y bordes de audio suavizados, con importes expresados como «un sol» o «un céntimo». Se ejecuta en el servidor y anuncia las ventas individuales nuevas, incluso con el navegador cerrado. [Interfaz de caja](INTERFAZ_CAJA.md).

El arranque de desarrollo con `php artisan tienda:iniciar` supervisa Laravel y el adaptador USB desde un solo proceso. [Lectores USB](LECTORES_USB.md).

El buscador de productos recupera el foco después de agregar líneas en caja o Compras y después de guardar fichas del catálogo. En el detalle de Compras, **Enter** permite avanzar por la misma columna. [Interfaz de caja](INTERFAZ_CAJA.md) · [Compras](COMPRAS.md).

**Caja USB rápida.** Laravel registra una venta individual pendiente por cada presentación activa escaneada con el lector libre, con independencia de la pantalla web. Para lectores existentes, verificar la atribución del operador antes del piloto. Al cambiar de pantalla por un enlace en la misma pestaña, la navegación espera la liberación del lector. [Lectores USB](LECTORES_USB.md).

El lector dedicado se identifica como `f219`. En desarrollo, arrancar el adaptador con `php artisan lectores:adaptador` y autorizar únicamente la ruta del lector dedicado. El gestor permite registrar el teclado de trabajo como inactivo. [Lectores USB](LECTORES_USB.md).

**Selección y reinicio de caja.** La API indica qué ventas de la fecha comercial de Lima pueden marcarse y la interfaz suma sus importes. Se vaciaron ventas, ventas individuales, compras y dependencias operativas en el entorno solicitado. Se conciliaron 11 existencias y se conservaron los 1 077 movimientos de apertura, los costos vigentes y la numeración de series. Hay una copia privada previa en `backups/`. El adaptador en modo de solo lectura detectó dos teclados USB. [Lectores USB](LECTORES_USB.md).

**Cierre interno de caja implementado.** Las nuevas capturas y cobros se registran antes de crear cabeceras. El cierre agrupa operaciones cobradas, conserva sobrantes de menos de S/ 30 y mantiene la trazabilidad. Se preservaron las ventas históricas. Los lotes internos están excluidos del envío fiscal. [Plan de caja](PLAN_CAJA.md).

**Revisión de caja y lectores.** Historial desde las cabeceras de `tbl_ventas`, alta directa de líneas con bonificación en el detalle de compra y búsqueda de Productos verificada en Chrome. El gestor Linux detecta candidatos y vincula lectores mediante una huella persistente. El piloto físico y la instalación del servicio están pendientes. [Lectores USB](LECTORES_USB.md).

**Caja y lectores.** Se añadieron sugerencias, estados visibles, historiales, selección de series y reserva de lectores. En ese corte se usó una simulación de venta directa. Las lecturas sin reserva esperan confirmación. El adaptador USB requiere una prueba con hardware. B001 y F001 están disponibles en simulación sin configurar el emisor. [Plan de caja](PLAN_CAJA.md).

**Interfaz de caja actualizada.** Navegación común, cobro por selección, calculadora de compras, búsqueda por código y filtros de terceros. Se aplicaron las migraciones de cobro agrupado y registros habituales. La pantalla de Ventas simula el comprobante. [Interfaz de caja](INTERFAZ_CAJA.md).

**Catálogos de clientes y proveedores disponibles.** Incluyen alta, búsqueda y administración de registros activos. Compras reutiliza el alta de proveedores. Se conservaron las tablas V3 existentes y las pruebas con escritura usaron datos ficticios. [Clientes y proveedores](CLIENTES_PROVEEDORES.md).

**Corte 5 — Compras y recepción implementadas.** Los administradores pueden registrar proveedores y borradores, confirmar recepciones y calcular el último costo sobre las unidades pagadas. En el esquema habitual se registró la migración sobre las tablas V3 existentes. Las recepciones de prueba se ejecutaron en MariaDB aislada. [Compras](COMPRAS.md).

**Corte 4 — Ventas individuales pendientes y confirmación separada de efectivo implementadas.** La caja web está habilitada en el esquema habitual. Las pruebas con escritura se ejecutaron en MariaDB aislada, con registros ficticios. La anulación total está habilitada para administradores tras confirmar la devolución completa del efectivo. Se verificaron el reverso de inventario, la auditoría y la concurrencia en MariaDB aislada. [Ventas individuales](VENTAS_INDIVIDUALES.md).

**Corte 3 — Inventario implementado.** Consulta de existencias, historial y ajustes auditados por administrador. Se verificaron cantidades fraccionarias, stock negativo y conflicto entre dos ajustes concurrentes en MariaDB aislada. El esquema habitual conserva sus 1 077 saldos sintéticos y movimientos de apertura. [Inventario](INVENTARIO.md).

**Corte 2 — Productos implementado.** Pantalla en `/productos` con búsqueda, ficha y edición de productos y presentaciones. El catálogo habitual conserva sus 1 077 productos y la migración de catálogo figura aplicada. Las pruebas de escritura usaron datos ficticios en SQLite y MariaDB aislada. [Productos](PRODUCTOS.md).

**Corte 1 — Acceso web implementado y probado en MariaDB aislada.** Incluye sesión por nombre de usuario, roles V3, alta local del primer administrador y gestión de vendedores en `/acceso`. Por HTTP se verificaron CSRF, permisos, desactivación, restablecimiento, cierre y caducidad tras simular 31 minutos de inactividad. La suite automatizada cubre el bloqueo tras cinco fallos y suma 9 pruebas y 63 aserciones. TypeScript y Vite compilaron.

En el esquema habitual ya estaban importadas las 37 tablas V3. Se verificó la equivalencia de las tablas de acceso y se registró la migración en el lote 1. `php artisan migrate` confirmó que no hay migraciones pendientes. La portada de acceso y sus activos respondieron 200, el endpoint de salud devolvió `ok` y la consulta de sesión sin autenticar devolvió 401. Falta crear el administrador inicial en el entorno habitual. [Puesta en marcha y contrato de acceso](ACCESO_WEB.md).

## Carga inicial del catálogo

Se incorporaron 24 categorías, 1 077 productos, 1 077 presentaciones y el mismo número de saldos y movimientos de apertura a `tiendadb_v3`. La carga usó una transacción, ensayada en MariaDB aislada con dos productos ficticios. La conciliación posterior por SQL confirmó los 1 077 saldos de 100 con mínimo 50 y sus movimientos. Estos saldos son sintéticos y requieren un conteo físico antes del uso comercial.

## Registro de Fase 0

**Fase 0 verificada en entorno aislado.** Laravel y Vue compilan y sirven la portada y GET `/api/v1/health`. La conexión de la aplicación a MariaDB aislada devolvió 200; la configuración habitual devolvió 503. El servidor habitual autenticó las credenciales y respondió a `SELECT VERSION()`, pero la selección del esquema configurado devolvió 1049. Queda pendiente resolver ese esquema para el uso habitual.

- `php artisan test`: 4 pruebas y 9 aserciones satisfactorias.
- `npm run build`: comprobación TypeScript y compilación Vite satisfactorias.
- HTTP local: portada, JavaScript y CSS respondieron 200. El endpoint devolvió los estados esperados en los dos entornos.
- V3: carga íntegra y pruebas sintéticas documentadas en [VALIDACION_V3.md](VALIDACION_V3.md). El manejo del error transitorio 1020 queda para el corte de ventas.
- Git: rama inicial sin commits y sin archivos en el índice. `.env` está ignorado y la plantilla es visible para Git. Se preservaron `.env`, `AGENTS.md`, el SQL V3 y sus reglas.
- Durante la Fase 0 se mantuvo el alcance de infraestructura.

## Piloto Android de ventas individuales

El módulo `android/` incorpora acceso, dirección LAN configurable, búsqueda, cámara, consulta por fecha, cobro por selección y anulación autorizada. Comparte las operaciones de caja con la web. La guía de compilación, conexión y pruebas está en [ANDROID_CAJA.md](ANDROID_CAJA.md).

La versión 0.1.1 reduce el visor de cámara y centra el área de lectura a la mitad del ancho del teléfono en vertical. Queda pendiente comprobar el encuadre con códigos impresos en el teléfono del piloto.

La versión 0.1.1 compila y pasa Android Lint. El repositorio conserva los archivos necesarios para reconstruir el APK desde una copia limpia. La prueba de cámara en un teléfono y los comentarios del piloto siguen pendientes.

## Comprobantes locales del 18/12/2026

La venta directa registra el efectivo al guardar, reserva correlativo y genera XML UBL 2.1 y PDF local. Ventas e Historial permiten imprimir en A4 o 58 mm. Se verificaron ambos tipos de documento, el cálculo del IGV, el bloqueo de POR_REVISAR, el rechazo de una factura sin RUC y el reintento idempotente en MariaDB aislada. El estado fiscal sigue pendiente. Falta probar la impresora del local y homologar. [Guía de comprobantes locales](COMPROBANTES_LOCALES.md)

## Base limpia de caja del 18/12/2026

La caja de desarrollo usa la copia `tiendadb_piloto_limpio`. Se vaciaron las operaciones de venta, cobro, cierre, comprobantes y lecturas de caja en la copia. Se retiró el efecto de las ventas de prueba sobre 14 existencias y se concilió el saldo con el último movimiento vigente. El catálogo, los accesos, los lectores y la compra anterior se conservaron. Los IDs de las operaciones vaciadas y las series B001 y F001 empiezan en 1. La base original y sus documentos se conservaron junto con un respaldo local privado.

## Envío manual a SUNAT Beta

Historial ofrece envío individual por comprobante con resultados en SweetAlert y bitácora separada. Se verificó por pruebas automatizadas el tratamiento de fallas SOAP y del CDR con observaciones. Queda pendiente probar la respuesta remota de Beta con XML ficticios y determinar el flujo de Resumen Diario para boletas. [Configuración de SUNAT Beta](PREPARAR_EMISOR_SUNAT_BETA.md)

El historial separa las acciones del estado fiscal y muestra el último resultado de Beta con el código y mensaje guardados. Se verificó la lectura del CDR aceptado de B001-1 en el piloto.

Los dos comprobantes del piloto se migraron a rutas legibles por entorno, emisor, fecha y folio. Se verificaron los XML, las vistas PDF y los CDR de ambos comprobantes. Una segunda ejecución dejó cero rutas pendientes.

**Boleta local al cobrar.** Las ventas individuales generan XML y PDF al confirmar cobros con S/ 5.00 o más en líneas con afectación definida. En MariaDB aislada se comprobaron el umbral exacto, la boleta solicitada por debajo del umbral, el cobro mixto, el historial y el reintento sin duplicados. Quedan pendientes la boleta diaria y el envío nocturno. [Ventas individuales](VENTAS_INDIVIDUALES.md)

**Boleta por operación y PDF bajo demanda.** Los nuevos cobros elegibles generan una boleta aunque el importe sea inferior a S/ 5.00. Los comprobantes nuevos guardan el XML y las vistas PDF se generan al abrirlas. Se verificó en MariaDB aislada una boleta de S/ 0.50, su reintento, los PDF en memoria, la lectura del PDF histórico y que un cobro compuesto solo por líneas POR_REVISAR conserve el pago sin generar venta ni boleta.

**Cola de boletas de prueba.** Cuando se activa explícitamente para una base aislada, el lanzador procesa un primer intento por nueva boleta ficticia en segundo plano. El historial permite reencolar las pendientes y el encabezado alerta a las 22:05. Se verificaron la separación del cobro, el intento único, el reenvío explícito y el horario con MariaDB aislada y respuestas remotas simuladas. [Cola de SUNAT Beta](PREPARAR_EMISOR_SUNAT_BETA.md#cola-y-aviso-al-cierre)

## Actualización del piloto Arch del 18/12/2026

Se aplicó la migración de comprobantes locales, se instalaron las dependencias de Composer y se compiló la interfaz web. Pasaron 31 pruebas de Laravel con SQLite en memoria y cuatro de audio en Python. El lanzador privado del piloto con `--host=0.0.0.0 --port=8000` arrancó el adaptador USB y la API respondió correctamente desde la IP LAN del propio servidor.

En esta instalación quedan pendientes el alta del emisor y sus series para comprobantes locales, la impresión física y las pruebas desde el teléfono y los lectores conectados. Para verificar un lector sin registrar ventas, usar **Lectores USB → Probar lector**.

## Actualización de Arch del 19/12/2026

Se actualizó el piloto a `24a12a4` con respaldo en frío y volcado SQL privado. El lanzador carga intl y SOAP además de PDO MySQL. Se aplicaron las dos migraciones de Beta y se configuró un directorio privado de comprobantes. Los envíos a SUNAT siguen desactivados.

Pasaron la compilación web, 33 pruebas de Laravel en SQLite en memoria y 4 de audio. La API de salud respondió y el acceso web devolvió HTTP 200 en localhost. Queda verificar los lectores físicos, la impresión y Android en LAN.

## Piloto ficticio de comprobantes en Arch del 19/12/2026

En esta PC, ejecutar `bash storage/app/private/piloto-ficticio/iniciar.sh` desde la raíz y abrir http://127.0.0.1:8010/acceso. Detener con Ctrl+C. La instancia privada de MariaDB usa su propio socket y el esquema `tienda_piloto`. El catálogo histórico permanece en la instancia anterior. El piloto ficticio guarda sus archivos en `storage/documentos/piloto-ficticio`. Los lectores, la voz y SUNAT Beta están desactivados en este lanzador.

Se verificaron el acceso del administrador y las series por API. El emisor ficticio de la guía tiene B001 y F001 con el siguiente correlativo 1. Hay cinco productos ficticios y un cliente de prueba con RUC. Queda emitir la primera boleta y factura locales y revisar el XML y las vistas PDF.

El lanzador ficticio ahora inicia el adaptador USB con un token independiente y sin heredar los teclados autorizados de la caja original. Se verificaron HTTP 200 en acceso y salud y los reportes del adaptador. Se detectó un candidato USB y una impresora portátil USB. Quedan por identificar el segundo lector y el controlador de la térmica y configurar su cola en CUPS.

Se detectaron los candidatos USB `f219` y `Scanner`. La cola local de CUPS `Advance_ADV7011N` usa papel de 58 × 260 mm a 203 dpi. El filtro local `pdftoadv7011` convierte PDF a ESC/POS con 384 puntos de ancho y recorta filas vacías al inicio y al final. El perfil y el instalador de esta PC están en `storage/app/private/piloto-ficticio/impresora/`. Pasaron la validación del PPD y la conversión de un PDF ficticio. Queda comprobar en papel el ancho, la legibilidad y el avance final, además de probar ambos lectores.

En i3 faltaba el agente gráfico de Polkit. Se instaló `polkit-gnome`, se configuró su inicio con la sesión y se validó la configuración con `i3 -C`. El asistente autorizó únicamente el f219. El adaptador lo detectó autorizado y accesible. Falta probar la lectura y confirmar su activación en el gestor. El segundo equipo requiere autorización independiente.

## Catálogo histórico en el piloto de lectores del 19/12/2026

A solicitud del usuario, la instancia local del puerto 8010 ahora combina los cinco productos ficticios con 1.077 productos históricos. Aunque el lanzador conserva el nombre `piloto-ficticio`, esta base ya contiene datos comerciales. Mantener SUNAT Beta desactivado y usar otra instancia exclusivamente ficticia para pruebas externas.

Se respaldó la base de destino y se copiaron en una transacción categorías, productos y presentaciones con sus códigos, precios y afectaciones. Se aplicaron saldos de prueba de 100 unidades por producto con movimiento inicial y mínimo de 50 según el importador del piloto. No se trasladaron terceros ni operaciones. Se verificaron 1.082 productos activos, 1.084 presentaciones, 1.082 códigos distintos y coincidencia de las 11 lecturas previas sin reprocesarlas. Pendiente comprobar una lectura nueva con cada equipo.

El usuario confirmó la impresión física en la Advance desde el diálogo del sistema con Ctrl+Mayús+P en Brave. Se retiró `--sin-voz` del lanzador del puerto 8010 y se inició el anunciador para la sesión en curso sin reiniciar la caja. PipeWire reprodujo la muestra de Daniela. La voz corresponde a las ventas individuales nuevas y excluye las ventas directas.

## Agrupación de productos al cobrar ventas individuales

Las boletas nuevas y el historial consolidan las capturas compatibles. Se conserva el esquema V3 y la trazabilidad de pagos, inventario y lecturas. Ver [flujo y consulta](VENTAS_INDIVIDUALES.md#productos-repetidos-en-un-cobro).

Pasaron 35 pruebas de Laravel con 339 aserciones. En una MariaDB aislada con datos ficticios se verificaron cuatro capturas (tres botellas y un paquete), dos detalles persistidos, el XML, el PDF de 58 mm, el historial, los movimientos y el reintento con un único pago de S/ 21,00. Queda verificar en papel una nueva boleta agrupada en la Advance.

## Impresión de tickets desde la caja

Se habilitó **Imprimir ticket** en Ventas, Ventas individuales e Historial. El piloto usa la cola Advance_ADV7011N mediante `IMPRESORA_TICKET`. Ver [cambio de impresora](COMPROBANTES_LOCALES.md#imprimir-ticket-en-la-caja).

Pasaron la compilación Vue y 39 pruebas Laravel con 359 aserciones. Se envió una única muestra ficticia a la Advance mediante el servicio de impresión de la aplicación. CUPS completó el trabajo 29 como datos raw. Queda confirmar en papel la nitidez, los acentos y el ancho de 32 columnas.

## Android en el piloto de Arch

El puerto 8010 solo atendía en localhost. Se habilitó el acceso en la IPv4 de la Wi-Fi para la sesión en curso y se añadió al lanzador privado el modo opcional [--lan](ANDROID_CAJA.md#piloto-privado-de-arch-en-el-puerto-8010). Salud y sesión CSRF devolvieron HTTP 200 desde la laptop en ambas direcciones. Queda confirmar el inicio de sesión desde el teléfono y el próximo arranque con la opción LAN.

## Revisión en Arch del 23/12/2026

La base independiente `tienda_revision` del servicio MariaDB recibió 16 migraciones y se habilitó la caja web. Se verificaron el acceso web, la salud de la API en la dirección LAN, el anuncio por Avahi, las consultas del adaptador USB y la síntesis de muestras con tres voces. Se compiló y verificó la firma del APK de prueba 0.1.3. Pasaron 42 pruebas de Laravel y cuatro de audio. Quedan pendientes las pruebas con teléfono, lector e impresora físicos y la configuración del emisor y las series. La revisión no importó el catálogo ni las operaciones del piloto anterior.

Después del alta del administrador se importaron las categorías, unidades, productos, presentaciones y existencias del piloto anterior. La carga transaccional comparó los registros con el origen y concilió los saldos con los movimientos iniciales. No se trasladaron ventas anteriores. La API respondió correctamente después de la carga.

## Anulación de ventas individuales en la web

La acción **Quitar captura** abre el formulario de anulación en SweetAlert2. Se comprobó en Brave con datos simulados que cancelar no envía solicitudes, que «Otro motivo» exige una descripción y que confirmar genera una sola solicitud. Pasaron la compilación web y las cuatro pruebas de IndividualSaleTest.

## Pruebas de series del 25/12/2026

Se preparó una instancia local independiente en el puerto web 8011 para pruebas manuales de SUNAT Beta con datos ficticios. Se verificaron las series activas B001 (boleta) y F001 (factura), ambas con contador inicial cero. El lanzador privado solicita crear el administrador la primera vez y carga el catálogo ficticio. La preparación no realizó envíos. Queda comprobar la respuesta remota de cada tipo desde Historial de ventas. La base de revisión conserva sus datos y el envío a Beta deshabilitado.

## Base de revisión y series locales del 25/12/2026

La instalación de revisión utiliza el servicio local de MariaDB y el esquema `tienda_revision`. Se verificaron 16 migraciones aplicadas y se dieron de alta B001 y F001 con un emisor ficticio para pruebas locales. El controlador de ventas mostró el siguiente correlativo 1 en ambas. El lanzador privado de revisión lee la conexión del entorno de Laravel. La instancia de Beta permanece separada para evitar enviar datos del catálogo comercial.

El lanzador local de Beta del puerto 8011 inicia la voz de caja para nuevas ventas individuales y mantiene los lectores USB desactivados. Se verificó el arranque del anunciador y pasaron las cuatro pruebas de audio. Queda comprobar la reproducción en los altavoces.

## Catálogo en la instancia del puerto 8011

La base de esta instancia ahora combina productos comerciales y ficticios. Se comprobó que el controlador de ventas devuelve B001 y F001 activas y que el inventario coincide con los movimientos. Los envíos de Beta se limitan a comprobantes de productos PILOTO- y requieren verificar que toda la operación sea ficticia. Sigue pendiente comprobar en la sesión del operador si se visualiza el selector de series.

El [comando de copia local](IMPORTAR_CATALOGO_PILOTO.md#copiar-entre-dos-bases-locales-del-proyecto) permite añadir productos sin editar las migraciones. En MariaDB temporal se probaron la vista previa, la carga inicial con series y la repetición sin duplicar movimientos ni cambiar correlativos. Pasaron 47 pruebas de Laravel.

## Serie en el cobro de ventas individuales

El lanzador de Beta indica B001 y el cobro buscaba ese valor en el ID numérico. Ahora se busca por código para valores alfanuméricos y por ID para valores numéricos. Se exige una única coincidencia activa de boleta y emisor. En MariaDB aislada se validaron registro, cobro, reintento sin duplicar la boleta, habilitación en Historial de ventas y llamada SOAP simulada. Queda verificar la respuesta externa con datos ficticios.

## Historial de comprobantes en Beta

Para el administrador, el historial distingue el comprobante generado localmente sin enviar del bloqueado por incluir líneas fuera del catálogo ficticio. La acción de envío lleva texto visible. El estado fiscal persistido se conserva. Se verificaron ambos casos en una base aislada con respuesta SOAP simulada.

## Firma de prueba del 25/12/2026

SUNAT Beta aceptó con código 0 la boleta ficticia B001-2 reenviada con firma RSA-SHA256 después de la respuesta 2335 por ausencia de firma. Se conservó el XML anterior en el almacenamiento privado del piloto. Se verificaron la firma, el hash del XML y el hash del CDR. En la instancia del puerto 8011 se activó la firma de nuevas boletas para el emisor de prueba. Renovar el certificado antes del 25/12/2027 (hora de Lima). No se habilitó el envío automático.
