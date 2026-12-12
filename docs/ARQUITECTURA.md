# Arquitectura

Monolito modular Laravel para una tienda en LAN. Vue 3 se sirve desde Laravel con activos compilados localmente. Android (Kotlin y Retrofit) comparte la API REST `/api/v1` y se comunica con Laravel. El backend es la fuente de verdad.

| Módulo | Responsabilidad | Depende de |
| --- | --- | --- |
| Acceso y dispositivos | Identidad, permisos y terminales autorizadas | Catálogos de roles y almacenes |
| Catálogo | Unidades, categorías, productos y presentaciones | Acceso para administración |
| Inventario | Existencias por producto y almacén, alertas y movimientos | Catálogo y acceso |
| Ventas y pagos | Cabecera, líneas, cobro y anulaciones auditadas | Acceso, catálogo e inventario |
| Compras | Proveedores, recepción, bonificaciones y último costo | Acceso, catálogo e inventario |
| Lectores | Identidad física, reservas y entrega de códigos | Acceso y caso de uso del módulo destino |
| Facturación | Series, documentos, cola fiscal e intentos de envío | Ventas completas, identidad fiscal y almacenamiento privado |

Los controladores y Form Requests manejan HTTP y validación. Los casos de uso futuros viven en `app/Modules/<Modulo>/Application`, con reglas en `Domain` cuando tengan complejidad propia y persistencia en `Infrastructure` cuando sea necesario. Los módulos coordinan escrituras mediante casos de uso explícitos y una transacción común. Frontend en `resources/js`, pruebas en `tests`, migraciones progresivas en `database/migrations`.

## Sincronización en LAN

La solicitud de una venta individual lleva un UUID estable por dispositivo. El servidor persiste la venta pendiente y su movimiento con el descuento de stock en una transacción. La confirmación posterior del efectivo guarda el pago y su auditoría en otra transacción. Los clientes consultan el día comercial de Lima, por ID descendente. Después del commit se publica una notificación mediante Reverb cuando se implemente. Al reconectar se consulta un estado reciente por REST, incluidas correcciones. Un fallo de red conserva la clave de una operación ya confirmada por el operador. Un lector desconectado o con reserva vencida se pausa hasta recuperar su destino.

## Lectores y documentos

El adaptador local Python/evdev identifica lectores autorizados y usa la API autenticada. Una reserva exclusiva por lector tiene token, propietario y vencimiento. El backend verifica la ruta y entrega el código al módulo indicado. El hardware se valida con lectores reales antes de habilitar ventas por escaneo.

La emisión con Greenter se hará desde ventas completas. Laravel reservará el correlativo y persistirá metadatos y un trabajo de envío. Un worker independiente gestionará envíos, consultas y resultados inciertos. Los documentos se escribirán con nombres inmutables fuera de la raíz pública, con publicación atómica, rutas relativas, tamaño y SHA-256. Habrá reconciliación de huérfanos y respaldo consistente de BD y archivos. Véase el contrato V3 para el protocolo.
