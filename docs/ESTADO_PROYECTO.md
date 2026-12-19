# Estado del proyecto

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

El buscador de productos recupera el foco después de agregar líneas en caja o compras y después de guardar fichas del catálogo. [Interfaz de caja](INTERFAZ_CAJA.md).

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
