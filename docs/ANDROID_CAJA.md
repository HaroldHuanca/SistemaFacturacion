# Tienda · Caja para Android

La app inicia sesión con las cuentas de administrador o vendedor del servidor. Comparte inventario, ventas individuales y permisos con la caja web. La búsqueda por teclado admite descripción, presentación, código interno y código de barras, incluso si solo se escribe un fragmento. Cada sugerencia muestra el código, la descripción, la presentación y el precio de venta. La cámara lee códigos de barras lineales con ZXing en el teléfono. Cada lectura válida registra una línea pendiente de cobro. La cámara consulta el código de barras exacto. Las presentaciones fraccionables piden cantidad antes de registrar.

La lista se actualiza cada 1,5 segundos mientras está visible. Permite consultar por fecha, marcar ventas del día, sumar sus importes y confirmar el efectivo con **Pago recibido**. El administrador puede anular con un motivo y debe confirmar la devolución total cuando corresponda. Si una operación pierde la conexión, **Reintentar operación** conserva la misma solicitud hasta obtener respuesta. El servidor sigue siendo responsable de los movimientos de inventario, las anulaciones y los cobros.

## Instalación y conexión

1. Compila el APK con un JDK 17 o 21 y Android SDK Platform 36. Configura `ANDROID_HOME` o abre la carpeta `android` en Android Studio.
2. Desde la raíz del repositorio ejecuta `./android/gradlew -p android :app:assembleDebug`. El APK queda en `android/app/build/outputs/apk/debug/app-debug.apk`.
3. Instala ese APK en el teléfono de pruebas o usa `adb install -r android/app/build/outputs/apk/debug/app-debug.apk` con la depuración USB habilitada.
4. Activa Avahi como se indica abajo e inicia `php artisan tienda:iniciar --host=0.0.0.0 --port=8000` en la LAN de pruebas. Si ya hay una instancia, ciérrala antes de volver a iniciarla. El firewall debe permitir desde la LAN el puerto de la aplicación y mDNS (UDP 5353). Mantén el puerto fuera del alcance de internet.
5. Conecta el teléfono y el servidor a la misma red. En Android toca **Buscar servidor** y elige **Caja principal**. Puedes cambiar ese nombre con `CAJA_NOMBRE_LAN` en el archivo privado de configuración del servidor. La caja elegida se recuerda y se vuelve a buscar al abrir la app. Si la red bloquea el descubrimiento, usa **Ingresar dirección**. Consulta la IPv4 del servidor con `ip -4 -br addr`.
6. Inicia sesión y prueba **Escanear**. Concede permiso de cámara cuando Android lo solicite. En el teléfono, el visor se abre en vertical y el recuadro de lectura ocupa aproximadamente la mitad del ancho. Centra el código completo dentro del recuadro. Si denegaste el permiso, puedes habilitarlo desde los ajustes de la app o usar el teclado.

### Activar el descubrimiento en Linux

Instala Avahi una vez en el servidor. En Arch Linux usa `sudo pacman -S avahi`. En Linux Mint usa `sudo apt install avahi-daemon avahi-utils`. Para una prueba en la sesión actual inicia el servicio con `sudo systemctl start avahi-daemon`. Ejecuta estos pasos con la cuenta administradora del equipo. El comando de la tienda publica el servicio `_tienda-caja._tcp` mientras Laravel escucha en una dirección LAN. Al detener la aplicación se retira su anuncio. Si Avahi está apagado o la red separa a los equipos, la conexión manual sigue disponible.

Para otro servidor o un proxy HTTPS, conserva la configuración manual de URL. El anuncio del lanzador sirve para descubrir la instancia de desarrollo por IPv4 privada. Para operar con cuentas reales, configura HTTPS antes de enviar contraseñas por la red y usa un certificado de confianza para Android.

### Acceso

**Mostrar contraseña** permite revisar lo escrito antes de enviarlo. Los intentos y la cuenta atrás corresponden a la sesión de inicio de sesión del teléfono. El bloqueo general de una cuenta sigue aplicándose en todos sus dispositivos. El servidor envía el mismo mensaje genérico si la cuenta se bloqueó desde otro dispositivo o si el nombre de usuario es incorrecto.

## Alcance del piloto

- Android 10 en adelante. El APK compila y apunta a la API 36 (Android 16). Las pruebas en teléfonos deben incluir Android 10 y la versión más reciente disponible.
- Con HTTP se aceptan IP privadas IPv4. Las credenciales viajan cifradas únicamente con HTTPS. Usa HTTP en una LAN de pruebas confiable y configura HTTPS antes de operar en redes compartidas.
- La app requiere conexión al servidor para confirmar ventas. Funciona en LAN sin internet. El escáner se activa desde la app y registra una lectura por apertura. Para lecturas sucesivas, vuelve a tocar **Escanear**.
- El teléfono reproduce el aviso de error. El dictado de precios sigue a cargo del servidor según su configuración de voz.
- La sesión se conserva en memoria mientras la app sigue abierta. La dirección del servidor y una solicitud temporal pendiente se guardan localmente. Si Android cierra el proceso, vuelve a iniciar sesión para revisar o reintentar dicha operación.
- Este es un APK de depuración para el piloto. Una distribución posterior requiere firma de producción y validar los permisos de red local al actualizar el SDK objetivo.

## Archivos del repositorio

El repositorio incluye el código Kotlin, los recursos, la configuración de compilación y el Gradle Wrapper completo, incluido `gradle-wrapper.jar`. Compila desde el clon del repositorio porque Android reutiliza el sonido `public/audio/error-caja.wav`. El APK, las cachés, los archivos del IDE, `local.properties` y las claves de firma se generan o configuran en cada equipo y se excluyen de Git.

## Pruebas del piloto

Con una base de pruebas, inicia sesión como vendedor y como administrador. Busca un nombre con ñ, escanea una presentación activa y un código desconocido, compara la lista web con Android, registra y cobra dos líneas juntas, y confirma que la anulación exige devolver el importe completo. Desconecta la red durante una prueba de registro y verifica que al reintentar aparezca una sola línea y un solo movimiento de inventario.

## Piloto privado de Arch en el puerto 8010

En esta laptop, para usar el teléfono en una Wi-Fi de confianza, inicia desde la raíz del proyecto con `bash storage/app/private/piloto-ficticio/iniciar.sh --lan`. Sin `--lan`, el lanzador sigue limitado a la laptop. El archivo es local de esta instalación. Evita iniciar dos veces el piloto.

El modo LAN toma la IPv4 privada de `wlan0` y mantiene la caja y los lectores en localhost. Guarda en Android la dirección que aparece en la terminal, por ejemplo `192.168.18.30:8010`. Usa la misma cuenta del piloto. Para comprobar conectividad antes de ingresar credenciales, abre `http://192.168.18.30:8010/api/v1/health` desde el teléfono sustituyendo la IP si cambia. Si no responde, revisa que ambos equipos estén en la misma red y que el router permita comunicación entre dispositivos. El lanzador privado debe iniciar la tienda con Avahi para que la caja aparezca en la búsqueda.
