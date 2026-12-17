# Roadmap por dependencias

1. Resolver la conexión al esquema de desarrollo y preparar las cuentas de ejecución y migración. Confirmar las primeras tablas y datos iniciales de referencia.
2. Acceso web y catálogo de productos implementados. Las migraciones están registradas en el entorno habitual. Añadir dispositivos y almacenes según los casos de uso posteriores.
3. Inventario, historial de movimientos y ajustes auditados implementados. Antes de operar, reconciliar la carga inicial sintética con el conteo físico.
4. Alta manual pendiente, confirmación posterior de efectivo y consulta compartida implementadas con idempotencia. La anulación total auditada exige confirmar que se devolvió todo el efectivo. Validar el límite de operaciones multilínea antes de habilitar el escaneo autónomo.
5. Compras y recepción implementadas. El último costo considera únicamente unidades pagadas. Integrar lectores y Android sobre los contratos REST y de reservas verificados.
6. Catálogos de clientes y proveedores implementados. **Pago recibido** por selección de filas pendientes y actualización periódica implementados en web. Venta directa con inventario y cobro en efectivo implementada. Integrar Android con la API. Definir la fórmula de la sugerencia de precio para el administrador.
7. Emitir comprobantes de operaciones completas tras la revisión con contador y fuentes SUNAT vigentes. Probar archivos, cola, recuperación y resultados inciertos en entorno de homologación.
8. Si corresponde, ensayar transición de datos históricos, conciliación, copias y restauración antes de habilitar el sistema.

El [plan de caja](PLAN_CAJA.md) detalla el piloto USB, la venta directa, la emisión y las dependencias de Android.

Cierre interno implementado con agrupación de cobros y arrastre de lotes menores a S/ 30. Sigue la emisión de venta directa y la validación tributaria del cierre antes de habilitar envíos.
