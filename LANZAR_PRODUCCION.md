# Encender la caja en Linux Mint

Para una instalación ya operativa. Tras la preparación inicial, enciende la PC y los periféricos, entra en la sesión de Mint de la caja, abre **Caja** desde el panel e inicia sesión en la aplicación. Comprueba los lectores, la voz y la impresora antes de atender.

**El servidor arranca al entrar en el escritorio.** La sesión local activa da acceso a los lectores mediante udev y a la salida de audio. Mantén la sesión abierta y evita la suspensión mientras haya terminales conectados. Cerrar la ventana web deja el servicio funcionando. Un lector libre puede registrar ventas aunque la ventana esté cerrada.

## 1. Revisar la instalación una vez

Usa la cuenta habitual de la caja, sin ejecutar Laravel como root. Se supone que el proyecto está en `~/SistemaFacturacion`. Si cambia, ajusta la ruta en los comandos y en la copia de `caja.service` (%h representa tu carpeta personal).

```bash
cd ~/SistemaFacturacion
command -v php curl lp lpstat
command -v pw-play || command -v aplay
systemctl is-active mariadb cups
systemctl is-enabled mariadb cups
test -f public/build/manifest.json && test ! -f public/hot && echo "Frontend local listo"
.venv/bin/python -c 'import evdev, piper, num2words, numpy'
.venv/bin/python tools/lectores/capturar.py --listar
ls .venv/voz/piper/
lpstat -h localhost -p -a
ss -ltn 'sport = :8000'
```

Si usas MySQL sustituye `mariadb` por `mysql`. Si faltan servicios, pide al administrador que revise su instalación y arranque al encender. Para MariaDB y CUPS ya instalados puede usar `sudo systemctl enable --now mariadb cups`. Confirma que /usr/bin/php sea el PHP de la instalación. Si faltan dependencias, consulta solo las secciones 1, 6 y 7 de la [guía Mint](docs/PILOTO_LINUX_MINT.md). Si faltan los recursos web, prepara el build con `npm run build` durante mantenimiento. No hace falta arrancar Vite.

Revisa en privado que el entorno operativo conserve APP_KEY, APP_ENV=production, APP_DEBUG=false, la base correcta, SUNAT_PRODUCCION_BASE coincidente y SUNAT_BETA_AUTOMATICO=false. Conserva los certificados, archivos de comprobantes y respaldos. No vuelvas a importar el catálogo, activar series, cambiar correlativos ni ejecutar migraciones como parte del encendido.

**Si el puerto ya está ocupado**, identifica el lanzador existente. Si ya hay un servicio gestionando la caja, conserva un único arranque. Para sustituir un proceso manual, espera a que terminen las operaciones y detenlo con Ctrl+C en su terminal antes de arrancar la unidad. Evita duplicar el adaptador USB o el anunciador.

## 2. Preparar el inicio automático

Desde la terminal del escritorio, una sola vez. Si ya existen archivos con estos nombres, compáralos antes de sustituirlos. Los comandos conservan los existentes.

```bash
cd ~/SistemaFacturacion
mkdir -p ~/.config/systemd/user ~/.config/autostart
cp -n tools/mint/caja.service ~/.config/systemd/user/
cp -n tools/mint/caja.desktop ~/.config/autostart/
systemctl --user daemon-reload
systemctl --user start caja.service
systemctl --user status caja.service --no-pager
curl -fsS http://127.0.0.1:8000/api/v1/health
```

Espera unos segundos y repite la consulta si acaba de arrancar. Debe devolver `{"status":"ok"}`. Comprueba HTTP y la conexión a la base. Revisa también los periféricos del paso 4. Mint ejecutará el archivo de autoinicio en cada sesión. La unidad reinicia el proceso si falla. No requiere habilitarla por separado.

Para una puesta en marcha manual sin instalar las plantillas, ejecuta `php artisan tienda:iniciar` desde la raíz y deja abierta esa terminal. El lanzador inicia la web, el adaptador y la voz cuando están configurados. CUPS funciona como servicio independiente.

### Terminales LAN y Android

La plantilla solo escucha en esta PC. **Si ya atiendes otras terminales, revisa esto antes de sustituir el arranque actual.** El lanzador usa `artisan serve`, servidor de desarrollo que puede bloquear otras solicitudes durante un envío lento. Para un despliegue permanente en red conviene preparar un servidor web con PHP-FPM y separar la supervisión de lectores y voz. Esa separación sigue pendiente.

Si la instalación actual usa el lanzador en una LAN privada aislada, conserva su configuración cambiando en la copia de la unidad `--host=127.0.0.1` por `--host=0.0.0.0`. Escuchará en todas las interfaces. Limita TCP 8000 a los equipos autorizados mediante el cortafuegos y evita exponerlo a Internet o redes de invitados. El tráfico HTTP viaja sin cifrar. Mantén disponible 127.0.0.1 porque el adaptador USB lo usa internamente.

Comprueba `systemctl is-active avahi-daemon` y `command -v avahi-publish-service` para el descubrimiento. Tras editar la unidad ejecuta `systemctl --user daemon-reload` y, fuera de operaciones, `systemctl --user restart caja.service`. En [Android](docs/ANDROID_CAJA.md) usa **Buscar servidor** o indica la IP LAN de la PC y puerto 8000. Desde otra terminal abre http://IP-DE-LA-CAJA:8000/acceso sustituyendo la IP.

## 3. Fijar la aplicación al panel de Mint

1. Comprueba que abre [Acceso](http://127.0.0.1:8000/acceso). Usa siempre la misma dirección local.
2. En el menú de Mint abre **Aplicaciones web** (Web Apps), pulsa **+**, pon **Caja** y pega `http://127.0.0.1:8000/acceso`. Elige tu navegador.
3. Pulsa el icono y selecciona **public/caja-512.png** dentro del proyecto. Es un recibo blanco con una marca verde sobre fondo azul oscuro. Guarda.
4. Busca **Caja** en el menú de Mint, haz clic derecho y elige **Añadir al panel** en Cinnamon. Si usas otra edición, añade el lanzador al panel desde su menú de aplicaciones.
5. Si prefieres que también se abra la ventana al entrar, añade **Caja** en **Aplicaciones al inicio** con un retraso de unos 15 segundos. Si la base tarda más, recarga la ventana. No agregues otra copia del servidor.

También puedes usar la opción de instalar del navegador si aparece. El manifiesto y los iconos son locales. La aplicación necesita el servidor de caja aunque no haya internet.

## 4. Verificar después del primer reinicio

- **Lectores USB**. Revisa que cada dispositivo esté conectado, vinculado y en el destino esperado. Si falta alguno, comprueba el listado del paso 1, LECTORES_TOKEN_LOCAL de al menos 32 caracteres y los permisos de [Lectores USB](docs/LECTORES_USB.md). Reconecta en el puerto autorizado. No ejecutes otro capturador. Un código válido con lector libre crea una venta pendiente y mueve stock. Para probar sin vender, abre **Lectores USB → Probar lector**, confirma que la prueba está activa y escanea dentro de los 45 segundos.
- **Sonido**. Selecciona la salida y volumen en Mint. En **Voz de caja** escucha la muestra y aplica la voz. Verifica el modelo .onnx y su .onnx.json, el sonido del encabezado y el permiso del navegador para reproducir audio. La muestra del navegador y el anuncio de precios del servidor usan salidas distintas. Comprueba el anuncio en la primera venta real. [Voz local](docs/INTERFAZ_CAJA.md).
- **Impresoras**. Imprime una página de prueba desde Mint. Como administrador abre **Impresoras**, elige la cola de CUPS y guarda el formato del equipo. Si falla, consulta `lpstat -h localhost -o` antes de repetir. Un trabajo pendiente puede salir al reconectar. [Impresión directa](docs/COMPROBANTES_LOCALES.md#imprimir-ticket-en-la-caja).
- **Facturación**. Verifica fecha y hora de Lima, emisor y serie. El arranque no envía boletas reales automáticamente. Revisa Historial y Resúmenes diarios según el [procedimiento de producción](docs/CONFIGURACION_FISCAL.md). Ante un envío incierto, comprueba la recepción antes de actuar. No repitas la venta ni envíes un comprobante ficticio.

## 5. Diagnóstico y parada

```bash
systemctl --user status caja.service --no-pager
journalctl --user -u caja.service -b -n 60 --no-pager
```

Busca avisos de arranque sin lectores, modelo ausente o puerto ocupado. Mantén privados los registros. Si la web responde pero falta un periférico, corrige la causa y reinicia el servicio cuando no haya operaciones en curso. Para detenerlo usa `systemctl --user stop caja.service`. Para cancelar el arranque futuro desactiva **Iniciar servidor de caja** en **Aplicaciones al inicio**. Antes de apagar, termina las operaciones y revisa trabajos de impresión y envíos pendientes.
