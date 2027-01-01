# Continuación del proyecto

Para cargar el catálogo operativo, usa el respaldo privado `legacy/bdtienda_filtrada.sql` y `tienda:importar-catalogo-produccion`. Revisa primero la vista previa. El archivo contiene 781 productos, de los cuales 729 son gravados, 8 exonerados y 44 por revisar. Conciliar los saldos de apertura por separado. [Carga del catálogo](CONFIGURACION_FISCAL.md#cargar-el-catálogo-filtrado-de-producción).

Para el corte fiscal, usar **Configuración fiscal**. Cargar el emisor y las credenciales en la base operativa designada. Después de cerrar B001 en el Facturador anterior, conciliar e introducir el último número asignado. La apertura provisional ya se aplicó. Antes de activar, verifica el canal SEE directo y el último RC de hoy. El primer envío requiere una operación real revisada y confirmación del administrador. Quedan pendientes el CDR real, la representación impresa y la consulta del cliente. [Configuración fiscal](CONFIGURACION_FISCAL.md).

Para probar la cola fiscal, configura el emisor y los receptores ficticios en el piloto, activa `SUNAT_BETA_AUTOMATICO` y arranca con `php artisan tienda:iniciar`. Comprueba el primer intento, la recuperación de pendientes y el avance en **Historial de ventas**. [Configuración de la cola](PREPARAR_EMISOR_SUNAT_BETA.md#cola-y-aviso-al-cierre)

Para probar bajas en esta PC, usa el piloto del puerto 8012. Desde **Historial de ventas** prueba primero un RA sobre una factura ficticia aceptada y después un RC con una boleta ficticia nunca otorgada. Guarda el resultado del ticket y del CDR de cada variante. [Recorrido de baja fiscal](BAJAS_FISCALES_BETA.md).

Para continuar la prueba de **Resúmenes diarios** en esta PC, inicia `bash storage/app/private/piloto-rc/iniciar.sh` desde la raíz y abre `http://127.0.0.1:8012/acceso`. La cuenta ficticia de este piloto está en el archivo privado `storage/app/private/piloto-rc/acceso.txt`. El resumen corregido `RC-20261227-2` está firmado y listo para enviar. El folio terminado en `-1` conserva el rechazo 2992 como antecedente. SUNAT Beta aceptó el resumen corregido con código 0 y se comprobó la integridad del CDR. [Resumen diario](RESUMEN_DIARIO_BETA.md).

Tras aplicar el cambio y compilar el frontend, reinicia la caja con `php artisan tienda:iniciar`. Comprueba que el f219 siga vinculado y que un código de un producto de prueba llegue a Ventas individuales. Los vínculos anteriores sin equipo conectado se pueden revisar en **Vínculos sin dispositivo detectado**. [Lectores USB](LECTORES_USB.md#reinicio-y-vínculos-anteriores).

La administración de la impresión directa está en **Impresoras**. Configura la cola en CUPS, selecciona el formato y prueba el botón con la impresora encendida y apagada. [Impresión](COMPROBANTES_LOCALES.md#imprimir-ticket-en-la-caja).

## Continuidad del 17/12/2026

- El piloto de Arch ya tiene la migración de ventas directas, administrador, catálogo histórico y asistente USB instalado. El lanzador privado de esa PC está fuera del repositorio. Para otro equipo consulta las [guías de instalación](../README.md).
- En Ventas individuales, el teclado y el lector libre comparten el error de producto desconocido. Revisa [Lectores USB](LECTORES_USB.md) para distinguir un rechazo de catálogo de una pérdida de conexión.
- El anunciador de [voz de caja](INTERFAZ_CAJA.md) reutiliza audios entre ventas y reinicios. En otra PC se empieza con la caché vacía. Para aplicar esta actualización recompila con `npm run build`, reinicia el lanzador y recarga la pantalla de caja. Estos cambios de audio no requieren migraciones.
- Para validar desde la raíz, ejecuta `php artisan test` y `.venv/bin/python -B -m unittest discover -s tests -p test_audio_precios.py` con las dependencias de voz instaladas. Las pruebas de audio usan un directorio temporal.
- En desarrollo se validaron los avisos por HTTP con dos lectores simulados, la venta manual y la caché con Piper, incluida una cantidad distinta de uno y dos voces. En la PC de caja queda comparar el volumen por teclado y USB y medir desde el escaneo físico hasta el inicio de la voz, con caché fría y después de reiniciar.

## Antecedentes de implementación

Disponible la carga del catálogo histórico a la base aislada del piloto. Importa productos y terceros desde el respaldo privado y conserva el inventario ya probado. [Importación del catálogo histórico](IMPORTAR_CATALOGO_PILOTO.md).

**Venta directa operativa.** La pantalla registra cabecera, detalles y salidas de inventario con una sola transacción. El efectivo se confirma al registrar la venta directa. Aplica la migración de ventas directas antes de arrancar. [Interfaz de caja](INTERFAZ_CAJA.md).

Lectores USB permite autorizar cada equipo en el escritorio de Linux y probar su lectura antes de activarlo. Instalar una vez el asistente local de Polkit en la PC de caja. [Lectores USB](LECTORES_USB.md).

El gestor de lectores admite alta y reemplazo con una lectura de prueba en puertos USB preparados una vez. Queda pendiente probar el lector por cable y el receptor inalámbrico en el local. [Lectores USB](LECTORES_USB.md).

Ventas individuales permite elegir la presentación directamente en las sugerencias de búsqueda. El catálogo ficticio incluye agua de 600 ml unitaria y por paquete. La guía de Mint recoge la instalación desde cero y los diagnósticos del piloto. [Guía del piloto](PILOTO_LINUX_MINT.md).

Las guías del piloto para [Arch Linux](PILOTO_ARCH_LINUX.md) y [Linux Mint](PILOTO_LINUX_MINT.md) incluyen la instalación desde un clon limpio y la carga del catálogo ficticio en una base aislada.

La caja emite un aviso cuando el producto no se encuentra. Se pueden registrar voces Piper locales adicionales desde un archivo de configuración. [Interfaz de caja](INTERFAZ_CAJA.md).

El encabezado permite probar las voces locales y un administrador puede elegir la voz de toda la caja. Los anuncios nuevos pueden sonar simultáneamente. [Interfaz de caja](INTERFAZ_CAJA.md).

El script de despliegue del negocio puede ejecutar `php artisan tienda:iniciar` en segundo plano. Este comando incluye la voz de caja, que necesita acceso a una salida de audio desde la cuenta de servicio. [Interfaz de caja](INTERFAZ_CAJA.md).

En Compras se verificó en navegador que el buscador recupera el foco al agregar una línea con el teclado, el ratón o una lectura USB simulada. En el próximo piloto, comprobarlo con el lector físico reservado para Compras. [Interfaz de caja](INTERFAZ_CAJA.md).

**Caja USB rápida.** Laravel registra una venta individual pendiente por cada presentación activa escaneada con el lector libre, con independencia de la pantalla web. Para lectores existentes, verificar la atribución del operador antes del piloto. Al cambiar de pantalla por un enlace en la misma pestaña, la navegación espera la liberación del lector. [Lectores USB](LECTORES_USB.md).

El lector dedicado se identifica como `f219`. En desarrollo, iniciar Laravel y el adaptador con `php artisan tienda:iniciar`. Autorizar únicamente la ruta del lector dedicado en `LECTORES_TECLADOS_PERMITIDOS`. El gestor permite registrar el teclado de trabajo como inactivo. [Lectores USB](LECTORES_USB.md).

Tras el reinicio operativo, registrar ventas nuevas para probar la selección y **Pago recibido**. Para el piloto USB, ejecutar `capturar.py --listar` antes y después de desconectar el lector. Configurar el token y arrancar el adaptador antes de abrir el gestor web. [Piloto USB](LECTORES_USB.md).

Leer [arquitectura](ARQUITECTURA.md), [estado](ESTADO_PROYECTO.md), [validación V3](VALIDACION_V3.md) y [roadmap](ROADMAP.md). El documento original de reglas está en `docs/database/tiendadb_v3_reglas.md`; esa ruta difiere de la prevista en AGENTS.md.

Para habilitar el acceso web, seguir [ACCESO_WEB.md](ACCESO_WEB.md). El esquema habitual conecta y el historial de Laravel incluye la migración de acceso.

## Arranque

Con Composer local y las variables de desarrollo ya configuradas, ejecutar:

```sh
composer install
npm ci
npm run build
php artisan test
APP_DEBUG=false php artisan tienda:iniciar
```

La portada está en `http://127.0.0.1:8000/` y consulta `/api/v1/health`. Habilitar `pdo_mysql` solo una vez si ya figura en `php -m`. Si se crea otro entorno, usar `.env.example` como plantilla. Los comandos de arranque no ejecutan migraciones.

## Comprobaciones de la fase

`git status`, `git ls-files`, `git check-ignore`, `php -m`, consultas PDO de solo lectura, instalación mediante Composer en directorio temporal, `check-platform-reqs`, `npm ls`, `npm run build`, `php artisan test`, `curl` local e importación por socket privado con `mariadb`. Las pruebas SQL usaron datos ficticios en una instancia temporal y no forman parte de la suite SQLite.

El paso operativo pendiente es crear el primer administrador y confirmar el flujo desde el navegador. El catálogo legacy está disponible en [Productos](PRODUCTOS.md). El corte de [inventario y movimientos](INVENTARIO.md) ya permite consultar y ajustar los saldos. La [venta individual en efectivo](VENTAS_INDIVIDUALES.md) se registra pendiente y permite confirmar el cobro por separado. La anulación total auditada está disponible tras la devolución completa del efectivo. Las devoluciones de comprobantes aceptados se registran desde Historial de ventas. [Compras](COMPRAS.md) ya registra borradores, entradas y bonificaciones. El costo con descuentos o bonificaciones se calcula sobre unidades pagadas. Los [catálogos de clientes y proveedores](CLIENTES_PROVEEDORES.md) están disponibles. **Pago recibido** ya confirma filas pendientes en conjunto desde la web. [Interfaz de caja](INTERFAZ_CAJA.md). Sigue el registro comercial directo, la asignación de lectores físicos y la integración fiscal. Los archivos históricos se mantienen fuera de Git.

Continuar con el [plan de caja](PLAN_CAJA.md). El gestor detecta y vincula lectores con un adaptador Linux. El siguiente piloto requiere hardware y autorización para configurar los permisos puntuales y el servicio. [Lectores USB](LECTORES_USB.md). El emisor y las series reales se configurarán en el corte de facturación.

El cierre interno ya está disponible en **Historial de ventas**. El siguiente corte debe definir la emisión de la venta directa y la conciliación fiscal asíncrona de ventas que requieren comprobante. [Plan de caja](PLAN_CAJA.md).

## Continuidad del piloto Android

Compilar y conectar la caja según [ANDROID_CAJA.md](ANDROID_CAJA.md). El siguiente incremento es probar el recorrido completo en teléfonos Android sobre una base de pruebas, incluyendo cámara, permisos, sincronización con la web y recuperación ante una interrupción Wi-Fi.

Para publicar los cambios de Android, incluye `android/` con el código fuente, los archivos Gradle y el Wrapper. La configuración de Git excluye los paquetes generados y los archivos locales de cada equipo. El README reúne las guías de prueba y los datos que conviene incluir en los reportes de GitHub.

## Continuidad de comprobantes locales

Aplica la migración en el piloto y prueba B001 y F001 con datos ficticios, papel A4 y 58 mm con las impresoras del local. Comprueba que el historial muestre el pago en efectivo desde el registro y que un reintento conserve un único pago. Confirma con el contador el tratamiento de los lotes de cierre y las afectaciones pendientes antes de la homologación. [Configuración y pruebas de comprobantes](COMPROBANTES_LOCALES.md)

## Inicio del piloto con caja limpia

Reanuda las pruebas en `tiendadb_piloto_limpio`. La ruta de documentos del piloto está separada del archivo anterior. El primer recorrido debe registrar y visualizar una boleta B001-1 y una factura F001-1, confirmar el efectivo en el historial y probar ambos tamaños de impresión. Los IDs de ventas individuales también comienzan en 1. Recarga las pantallas del piloto antes de usar la caja para descartar selecciones de la sesión anterior.

La [guía de preparación para SUNAT Beta](PREPARAR_EMISOR_SUNAT_BETA.md) reúne la lista para la visita al local, la carga del emisor en otra PC y la revisión de los XML de prueba.

El botón **Enviar a SUNAT Beta** se habilita solo en la base aislada configurada. Aplica la nueva migración, completa el ubigeo, genera comprobantes ficticios y revisa `tbl_envios_sunat_beta` tras los primeros intentos. [Configuración de SUNAT Beta](PREPARAR_EMISOR_SUNAT_BETA.md)

Para reorganizar una instalación con comprobantes previos, ejecuta la [migración de archivos](COMPROBANTES_LOCALES.md#organización-y-migración-de-archivos) con la caja pausada y el nombre de la base conectada.

La caja genera boletas locales para cobros elegibles. Cada nuevo cobro elegible genera su propia boleta. El siguiente corte es el envío nocturno y la exportación para el contador de las líneas POR_REVISAR. [Boleta al confirmar el cobro](VENTAS_INDIVIDUALES.md#boleta-al-confirmar-el-cobro)

La [cola de SUNAT Beta](PREPARAR_EMISOR_SUNAT_BETA.md#cola-y-aviso-al-cierre) requiere su migración, activación en el piloto y el proceso supervisado por `tienda:iniciar`. La hora del aviso se configura con `SUNAT_HORA_ALERTA`. La automatización de producción y el Resumen Diario siguen pendientes.

Usa [Arch Linux](PILOTO_ARCH_LINUX.md) o [Linux Mint](PILOTO_LINUX_MINT.md) como guía de despliegue del piloto. Ambas incluyen la restauración de la base y sus documentos, la instalación del lector y la voz, y la prueba de boletas y facturas tras aplicar las migraciones.

Historial de ventas permite registrar devoluciones totales y parciales, emitir el XML y abrir la impresión de la nota de crédito. Aplica la migración de devoluciones y configura las series tipo 07 para cada clase de documento. El siguiente corte es el envío de las notas y el registro de su CDR. La configuración y la matriz de casos están en [Comprobantes locales](COMPROBANTES_LOCALES.md#devoluciones-y-correcciones-fiscales).
