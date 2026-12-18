# Interfaz de caja

Al iniciar sesión se abre **Ventas individuales**. La barra lateral reúne Ventas individuales, Ventas, Compras, Productos e Inventario, Clientes y Proveedores. El encabezado muestra el módulo activo y el usuario. Las opciones administrativas siguen los permisos de la API. Los sonidos del navegador están activos por defecto y se pueden silenciar desde el encabezado. Un código desconocido leído con el lector libre activa el aviso en el servidor aunque el navegador esté cerrado. Tailwind mantiene la base visual, Bootstrap aporta la cuadrícula de Ventas, SweetAlert2 se usa en confirmaciones y Lucide en navegación. Los archivos se compilan localmente para su uso en LAN.

Después de agregar una línea en Ventas individuales, Ventas o Compras, el foco vuelve al buscador de productos. En Productos vuelve al buscador después de guardar la ficha. Así se puede seguir ingresando artículos por descripción con el teclado.

## Ventas individuales

Busca por descripción, código interno o código de barras. La tabla muestra primero las filas más recientes y consulta el estado periódicamente mientras la pestaña está visible. Marca filas pendientes de una misma venta y usa **Pago recibido**. El total aparece en una barra fija. La API confirma todos los pagos y conserva el vínculo de la selección con las ventas originales. Un reintento recupera el resultado con el mismo UUID. Si otra terminal cobró una fila, la operación completa se rechaza. La API está disponible para la futura interfaz Android.

`POST /api/v1/ventas-individuales/cobros` recibe `ventas` (IDs de filas del día comercial) y `solicitud_id` (UUID v4). Las filas deben pertenecer a un solo almacén. Los movimientos de salida existentes se conservan. Un administrador puede anular una captura pendiente o devolver un cobro completo, incluidas todas las filas de una selección vigente.

### Voz de caja

`php artisan tienda:iniciar` inicia la voz de caja en segundo plano. El encabezado **Voz de caja** permite escuchar las voces instaladas en el navegador. Un administrador puede aplicar la voz elegida a toda la tienda. La selección se guarda en el servidor y se aplica a las siguientes ventas sin reiniciar. Prepara el entorno Python local `.venv` e instala `pw-play` (o `aplay`) en el equipo que reproduce el audio. Elige una salida de sonido accesible para la cuenta que ejecuta la tienda. La voz se genera en español y funciona sin conexión a internet después de esta instalación:

```sh
.venv/bin/python -m pip install -r tools/audio/requirements.txt
mkdir -p .venv/voz/piper
voz_piper_url=https://huggingface.co/rhasspy/piper-voices/resolve/b955d4c0b44d917ff51af8cd5710545f874ccc54/es
for voz in es_AR/daniela/high/es_AR-daniela-high es_ES/sharvard/medium/es_ES-sharvard-medium es_ES/mls_10246/low/es_ES-mls_10246-low; do
  for extension in onnx onnx.json; do
    curl -fL "$voz_piper_url/$voz.$extension" -o ".venv/voz/piper/${voz##*/}.$extension" || exit 1
  done
done
.venv/bin/python tools/audio/anunciar.py --modelo .venv/voz/piper/es_AR-daniela-high.onnx --muestra .venv/voz/piper/daniela.wav
.venv/bin/python tools/audio/anunciar.py --modelo .venv/voz/piper/es_ES-sharvard-medium.onnx --locutora 1 --muestra .venv/voz/piper/sharvard.wav
.venv/bin/python tools/audio/anunciar.py --modelo .venv/voz/piper/es_ES-mls_10246-low.onnx --muestra .venv/voz/piper/mls.wav
```

Fichas y atribuciones de [Daniela](https://huggingface.co/rhasspy/piper-voices/blob/main/es/es_AR/daniela/high/MODEL_CARD), [Sharvard](https://huggingface.co/rhasspy/piper-voices/blob/main/es/es_ES/sharvard/medium/MODEL_CARD) y [MLS 10246](https://huggingface.co/rhasspy/piper-voices/blob/main/es/es_ES/mls_10246/low/MODEL_CARD).

Al registrar una venta individual por teclado o lector, el servidor anuncia el precio de la presentación. En cantidades distintas de uno anuncia también el importe total. Dos hilos preparan los audios. Cada anuncio empieza cuando su archivo está disponible, hasta doce reproducciones simultáneas. Para mezclar las salidas de audio se usa PipeWire o un dispositivo ALSA que admita mezcla. La síntesis recorta las zonas débiles al inicio y al final y suaviza los cortes. Solo se anuncian ventas nuevas mientras el anunciador está operativo. Los reintentos de una venta ya guardada no repiten el anuncio. Para arrancar sin voz, usa `--sin-voz`.

La primera venta individual de un precio genera un WAV en `storage/app/private/audio-precios/`. Otros productos con el mismo precio reutilizan el archivo incluso después de reiniciar. Si el anuncio incluye el total, se reutiliza cuando coinciden ambos importes. Cada voz tiene su propia caché. La regla explícita de `.gitignore` excluye toda la carpeta de caché. Los archivos quedan fuera de Git y pueden eliminarse con el anunciador detenido para recuperar espacio. Se regeneran al siguiente uso.

#### Añadir otra voz

Descarga desde el [catálogo de Piper](https://huggingface.co/rhasspy/piper-voices/tree/main/es) el par `modelo.onnx` y `modelo.onnx.json` de la misma voz. Revisa la ficha y la licencia para el uso en tienda. Ambos archivos deben ser compatibles con Piper. El formato ONNX por sí solo no identifica un modelo compatible.

1. Copia ambos archivos a `.venv/voz/piper/`.
2. Añade una entrada a `.venv/voz/piper/voces.json`. Si el archivo ya existe, conserva las entradas anteriores. Usa un identificador nuevo y el nombre del modelo sin `.onnx`.

```json
{
  "voz-prueba": {"nombre": "Mi voz de prueba", "modelo": "modelo", "locutora": 0}
}
```

3. Genera la muestra con el mismo identificador para habilitar **Escuchar**.

```sh
.venv/bin/python tools/audio/anunciar.py --modelo .venv/voz/piper/modelo.onnx --locutora 0 --muestra .venv/voz/piper/voz-prueba.wav
```

4. Recarga la página y abre **Voz de caja**. El número de locutora corresponde al identificador de hablante del modelo. En una voz de una sola persona usa `0`. Si la aplicación había arrancado sin ningún modelo instalado, reiníciala para iniciar el anunciador.

## Ventas

**Registrar venta** guarda la cabecera y todos los detalles en una transacción. El servidor valida los precios vigentes y descuenta del inventario la cantidad multiplicada por la equivalencia de cada presentación. Cada detalle queda vinculado a un movimiento de salida. Si el saldo queda negativo, la pantalla muestra una advertencia.

El documento solicitado y la serie elegida se conservan para la futura emisión. Puedes registrar la venta antes de configurar las series. El correlativo se reservará al emitir el comprobante. En **Historial de ventas**, usa **Pago recibido** al confirmar que llegó el efectivo. El cobro queda vinculado a la venta y conserva el saldo de inventario. Los reintentos con la misma solicitud recuperan la venta ya registrada.

Aplica la migración de ventas directas con `php artisan migrate` antes de arrancar la versión actualizada.

## Compras, productos y terceros

- Compras usa `proveedorhabitual` como selección inicial. El último costo en unidad base se convierte a costo por presentación. Cantidad, costo, subtotal y total se recalculan. Para `GRAVADO` se usa 18% en la calculadora. La confirmación de compra aplica el flujo de recepción existente.
- Productos abre directamente una ficha si hay un único resultado y muestra una tabla para coincidencias múltiples. En el modo de código de barras, una lectura desconocida con una ficha abierta ofrece crear un nuevo producto a partir de esa ficha. Se prepara un formulario y el original se conserva.
- Clientes y proveedores muestran primero `clientehabitual` y `proveedorhabitual` cuando están activos. El administrador puede filtrar registros inactivos sin eliminar su historial.
- Ventas, Compras y Productos pueden reservar lectores USB registrados. Consulta [Lectores USB](LECTORES_USB.md) para instalar y validar el adaptador.

Los historiales se abren desde la barra lateral. Ventas consulta `tbl_ventas`. Compras añade directamente cantidad 1 si la búsqueda identifica una presentación y permite editar la bonificación en el detalle. El [plan de caja](PLAN_CAJA.md) recoge la validación y los próximos incrementos.
