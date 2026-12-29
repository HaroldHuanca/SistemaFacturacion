# Configuración fiscal

Abre **Configuración fiscal** con una cuenta administradora. Para guardar datos usa el navegador en la PC del servidor mediante localhost o una conexión HTTPS. Cada cambio pide la contraseña de la cuenta local que está usando la pantalla.

1. **Datos del emisor.** Guarda el RUC, razón social, domicilio, ubigeo, código de establecimiento y régimen. Cuando hay un único emisor activo, se precargan sus datos en una ficha nueva. Confirma el código de establecimiento si se había asignado el valor predeterminado `0000`. Guarda la ficha antes de continuar. El borrador se aplica al preparar las series.
2. **Certificado y acceso a SUNAT.** En la base de producción, carga el PKCS#12 del emisor y su contraseña, y guarda el usuario secundario SOL. Se comprueba el RUC del titular, la vigencia y la presencia de la clave privada. La pantalla indica que las credenciales se guardaron. La vigencia del registro en SOL y los permisos del usuario todavía se comprueban con SUNAT.
3. **Series.** Al concluir la emisión del sistema anterior, concilia el último `B001` asignado, incluidos los pendientes de envío. Revisa también si se usó `F001`. En la pantalla, ingresa el último `B001`, revisa los siguientes folios y pulsa **Preparar producción**. En una base sin facturas, se prepara `F001-1`. Una serie con historial conserva su correlatividad.
4. **Activación.** El botón permanece deshabilitado hasta integrar el envío real. Guardar credenciales o preparar las series no envía documentos. El corte prevé una activación explícita y separada de la numeración.

## Ajustes del servidor

- Ejecuta `php artisan migrate` y `npm run build`.
- En el entorno privado indica la base operativa exacta en `SUNAT_PRODUCCION_BASE`. Usa una base separada del piloto y de Beta. La preparación de series y la carga de secretos requieren esa coincidencia.
- `SUNAT_FECHA_INICIO_PRODUCCION` usa `2027-01-01` por defecto. La preparación de series se habilita a partir de esa fecha de Lima.
- Los certificados se conservan fuera de la raíz web, en `storage/certificates/produccion`. Su contraseña y las credenciales SOL se cifran con la clave de la aplicación. Protege esa clave y el respaldo privado del certificado junto con el respaldo de la base. La bitácora registra el administrador, la acción y los correlativos, omitiendo credenciales y claves.
- La emisión de comprobantes en la base identificada para producción permanece bloqueada hasta integrar la activación. Los pilotos y sus datos conservan su propio flujo de prueba.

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
