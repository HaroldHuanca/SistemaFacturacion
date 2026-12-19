# Evaluación de entrega del sistema de facturación

**19 de diciembre de 2026 · Versión local basada en `24a12a4` con cambios pendientes de incorporar a Git.**

**Decisión recomendada** — Entregar una versión piloto para evaluación supervisada y mantener abierto el proyecto integral. Conservar el procedimiento vigente del negocio para registrar operaciones oficiales mientras se valida el reemplazo. Si el acuerdo comercial contempla una fase independiente de caja, el cliente puede aceptar esa fase con sus limitaciones por escrito.

## Qué se puede demostrar

Se evaluó el alcance del [roadmap](ROADMAP.md), el [plan de caja](PLAN_CAJA.md) y las [reglas de negocio](database/tiendadb_v3_reglas.md). Las notas históricas incluyen tareas ya implementadas, entre ellas la persistencia de venta directa. Se priorizaron el código actual y las pruebas. No se identificó un acta contractual que asigne pesos o defina la aceptación final.

| Área | Evidencia disponible | Qué falta para aceptar |
| --- | --- | --- |
| Acceso, catálogo y terceros | Perfiles, permisos, búsqueda, productos, presentaciones, clientes y proveedores. | Validar cuentas y catálogo definitivo con el dueño. |
| Inventario y compras | Recepción, último costo, ajustes, movimientos y stock negativo con advertencia. | Conciliar saldos físicos y comprobar una recepción y su costo con el responsable. |
| Ventas y cobros | Venta directa, capturas pendientes, selección, efectivo, reintentos y detalle consolidado. | Resolver las excepciones de emisión y probar conciliación de caja con operaciones simultáneas. |
| Cierre y correcciones | Cierre interno y reversos de operaciones admitidas. | Definir qué hacer con cada cobro pendiente y completar la corrección de operaciones documentadas. |
| Lectores, voz e impresión | Adaptador USB, avisos, tres voces y ticket nativo. La impresión física fue confirmada. | Repetir con dos lectores y comprobar recuperación tras desconexión. El QR físico quedó sin lectura confirmada. |
| Android y red local | Cliente Kotlin y API. Se comprobó la respuesta desde la laptop por la IP de red. | Confirmar desde el teléfono del cliente el acceso, escaneo, cobro y reconexión. Revisar la protección de credenciales y la distribución de la aplicación. |
| Facturación electrónica | XML, firma opcional, PDF, envío y cola Beta con registro de respuestas. | Completar la emisión real, la representación impresa y la recuperación ante errores para la modalidad del emisor. |
| Instalación y continuidad | Hay guías de instalación y respaldos locales documentados. | Reproducir la instalación desde una versión identificada y restaurar datos y documentos en otro entorno. |

## Riesgos que impiden el cierre

1. **Pago mayor que el comprobante.** [CobrarLineas](../app/Modules/Ventas/Application/CobrarLineas.php) registra todo el efectivo. [GenerarBoletaDeCobro](../app/Modules/Ventas/Application/GenerarBoletaDeCobro.php) suma únicamente las líneas con afectación definida y las vincula a una venta. [CerrarCaja](../app/Modules/Ventas/Application/CerrarCaja.php) omite el grupo si alguna línea ya está vinculada. La advertencia en pantalla deja una diferencia que ese cierre no resuelve. Ejemplo deducido del código, con importes ficticios: S/ 8 clasificados más S/ 2 por revisar producen S/ 10 cobrados y S/ 8 en la boleta. Acordar el tratamiento con el contador. Probar también el cobro íntegramente pendiente y el que requiere identificar al comprador. Cada diferencia debe tener seguimiento y resolución sin cobro ni descuento de stock duplicado.
2. **Emisión y correcciones.** [ServicioSunatBeta](../app/Modules/Facturacion/Infrastructure/ServicioSunatBeta.php) apunta a pruebas. [AnularVentaIndividual](../app/Modules/Ventas/Application/AnularVentaIndividual.php) impide el reverso ordinario de operaciones con comprobante. La [guía de SUNAT sobre Beta](https://orientacion.sunat.gob.pe/12-pautas-servicio-beta) delimita las pruebas de estructura XML. Validar con el contador el procedimiento aplicable al emisor, incluyendo firma, correlativos, envío, constancias, rechazos, correcciones y contingencias. Véase el [sistema de emisión del contribuyente](https://cpe.sunat.gob.pe/sistema_emision/see_contribuyente). Mantener la base mixta fuera de Beta.
3. **Datos de apertura.** El piloto mezcla 1.077 productos históricos y cinco ficticios. Los históricos se cargaron con saldos iniciales de prueba de 100 unidades por producto. Preparar una base limpia, validar precios y afectaciones, registrar el conteo físico y conciliar los movimientos. Conservar la copia del piloto separada.
4. **Continuidad.** La instalación actual usa un lanzador privado y el servidor de desarrollo. Preparar el arranque del servicio, permisos, acceso de red y recuperación. La versión revisada incluye archivos todavía fuera de Git, entre ellos el botón y el servicio de impresión. Verificar desde una instalación limpia que se pueden recuperar la aplicación, los saldos, las series, los XML y las constancias sin exponer secretos.

## Prueba de aceptación propuesta

Realizarla con datos ficticios en un entorno aislado. Registrar fecha, versión, responsable, resultado y diferencias en cada paso.

- [ ] El dueño inicia la caja tras reiniciar la PC y entra como vendedor. Las funciones administrativas permanecen restringidas.
- [ ] Recibe una compra, confirma el costo y vende unidades y paquetes del mismo producto. El saldo coincide con el conteo esperado.
- [ ] Dos lectores y el teléfono registran operaciones distintas. Una desconexión y un reintento no duplican ventas, movimientos ni pagos.
- [ ] Sin internet se vende, cobra e imprime. Al recuperar la conexión, el sistema procesa cada pendiente una sola vez y permite investigar respuestas inciertas.
- [ ] Se resuelven un cobro mixto, una corrección posterior a la emisión y un rechazo. El cierre explica la totalidad del efectivo, las ventas y los pendientes.
- [ ] Se recupera un respaldo en otro entorno y se verifican saldos, correlativos, documentos y acceso a la caja.
- [ ] El cliente recibe la versión identificada, instrucciones de operación, recuperación y soporte. Confirma qué acepta y qué queda expresamente fuera del alcance.

## Verificación de esta revisión

Pasaron `php artisan test` con SQLite en memoria (39 pruebas y 359 aserciones), las cuatro pruebas de audio con `.venv/bin/python -B -m unittest discover -s tests -p test_audio_precios.py`, la compilación con `npm run build` en un directorio temporal y `git diff --check`. Existen pruebas previas documentadas en MariaDB aislada. En esta revisión no se ejecutaron operaciones comerciales, pruebas físicas, restauraciones ni envíos externos.

**Siguiente tarea recomendada** — Reproducir con datos ficticios el cobro mixto en MariaDB, acordar su tratamiento con el contador y exigir que el cierre detecte y permita resolver el importe pendiente. Antes de ampliar el alcance, acordar con el cliente si requiere devoluciones parciales, arqueo, pagos a proveedores o sugerencias de precio.
