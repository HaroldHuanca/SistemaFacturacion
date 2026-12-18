# Roadmap por dependencias

1. Resolver la conexión al esquema de desarrollo y preparar las cuentas de ejecución y migración. Confirmar las primeras tablas y datos iniciales de referencia.
2. Acceso web y catálogo de productos implementados. Las migraciones están registradas en el entorno habitual. Añadir dispositivos y almacenes según los casos de uso posteriores.
3. Inventario, historial de movimientos y ajustes auditados implementados. Antes de operar, reconciliar la carga inicial sintética con el conteo físico.
4. Alta manual pendiente, confirmación posterior de efectivo y consulta compartida implementadas con idempotencia. La anulación total auditada exige confirmar que se devolvió todo el efectivo. Validar el límite de operaciones multilínea antes de habilitar el escaneo autónomo.
5. Compras y recepción implementadas. El último costo considera únicamente unidades pagadas. Mantener el piloto USB y probar el comportamiento de distintas familias de lectores.
6. Catálogos de clientes y proveedores, cobro por selección y venta directa implementados. Android ya consume la API de ventas individuales con acceso, búsqueda, cámara, cobro y anulación. Completar las pruebas en teléfonos y definir la fórmula de la sugerencia de precio para el administrador. [Guía de Android](ANDROID_CAJA.md)
7. XML UBL 2.1, firma local opcional y PDF térmico disponibles para ventas directas. Revisar con el contador los lotes de cierre y validar reglas SUNAT, representación fiscal, cola, recuperación y CDR en homologación. [Comprobantes locales](COMPROBANTES_LOCALES.md)
8. Si corresponde, ensayar transición de datos históricos, conciliación, copias y restauración antes de habilitar el sistema.

El [plan de caja](PLAN_CAJA.md) detalla el piloto USB, la venta directa, la emisión y las dependencias de Android.

Cierre interno implementado con agrupación de cobros y arrastre de lotes menores a S/ 30. Sigue la validación tributaria del cierre antes de implementar el envío.
