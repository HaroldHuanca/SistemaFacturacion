# Lectores USB en el servidor Linux

## Código desconocido en Ventas individuales

Un lector libre envía el código al servidor. Si ninguna presentación activa de un producto activo coincide, el servidor marca la lectura como atendida y devuelve `codigo_no_encontrado`. No registra una venta ni mueve inventario. Comprueba la presentación, su estado y los ceros iniciales antes de cambiar permisos.

El listado del día expone en `aviso_usb` el identificador del último rechazo durante 12 segundos. Cada pestaña recuerda el último identificador para evitar repetir el aviso al actualizar el listado. Si se reciben varios rechazos entre consultas, solo se muestra el último. El teclado y el lector usan «Producto no encontrado.» y el mismo WAV.

La caja visible en localhost envía `X-Caja-Visible`. Durante tres segundos desde la última consulta del día, el adaptador deja el audio al navegador. Sin esa señal intenta reproducirlo con `pw-play` o `aplay`. El aviso registra qué salida recibió el audio. Si vuelve a abrirse la caja, muestra el mensaje visual de los rechazos atendidos por el adaptador. Si falta sonido, revisa el control del encabezado, los permisos de reproducción del navegador y la salida de audio de Linux.

El módulo **Lectores USB** muestra los dispositivos que reporta el adaptador local. Por defecto se muestran los posibles escáneres y los teclados USB, incluidos los lectores antiguos que se identifican como teclado. La identificación usa metadatos de udev y requiere un dispositivo USB con interfaz de teclado, identidad estable y una ruta estable `/dev/input/by-id/...-event-kbd` o `/dev/input/by-path/...-event-kbd`. Se excluyen interfaces identificadas como ratón, panel táctil, pantalla táctil, mando o interruptor. La clasificación por fabricante y nombre puede ser incompleta.

**Detectar** un equipo no abre el dispositivo. El administrador puede guardar un teclado sin autorización local como inactivo. Para capturar un equipo, debe vincularlo como lector dedicado o activarlo después de autorizar su ruta. Para un lector en modo teclado, configura un puerto dedicado o autoriza la ruta individual mediante `--permitir-teclado`. Usar este parámetro solo para un escáner que udev presenta como teclado. No ofrecer el teclado habitual como lector.

Al iniciar, el adaptador vuelve a detectar dispositivos y solicita los vínculos activos en BD. Antes de abrir captura exclusiva verifica la identidad, el descriptor y las teclas esperadas. Si el dispositivo se desactiva, se desconecta, falla la conexión con Laravel o se detiene el adaptador, se cierra el descriptor y se libera la captura. Al salir abruptamente del proceso el sistema operativo cierra el descriptor. Mientras el adaptador no tiene la captura, las teclas pueden volver a llegar al escritorio. Durante ese intervalo evita escanear.

## Reinicio y vínculos anteriores

Inicia la caja con `php artisan tienda:iniciar`. El adaptador recupera los vínculos activos de la base de datos y abre los lectores que Linux permite usar. Si Laravel deja de responder o el equipo se desconecta, libera la captura. Al restablecerse la conexión reanuda la captura automáticamente. Usa la cuenta de Linux que tiene permiso de lectura del dispositivo. Si la PC inicia la aplicación con un script propio, usa ese mismo comando y esa misma cuenta.

La huella usa fabricante, modelo e interfaz USB, junto con el número de serie cuando Linux lo informa o el puerto cuando no lo informa. El adaptador reconoce las huellas anteriores de las rutas que udev aún anuncia. El gestor muestra cada lector detectado una vez. Las configuraciones que no coinciden con un equipo conectado se pueden consultar y desactivar en **Vínculos sin dispositivo detectado**.

El `f219` de desarrollo no informa número de serie. Déjalo en el mismo puerto si quieres conservar su vínculo y permiso. Si lo mueves, selecciona **Reemplazar lector** al activar la nueva conexión para conservar el historial del vínculo anterior.

## Autorizar un lector por dispositivo

Si vas a actualizar una PC que ya usa el piloto, sigue primero la [secuencia de actualización](ACTUALIZAR_PC_PILOTO.md).

Instala el asistente una vez en la PC que ejecuta el adaptador. El archivo instalado queda fuera del clon y bajo propiedad de root. Ejecuta este comando desde la raíz del repositorio. El escritorio de la cuenta que inicia la tienda debe tener un agente de autenticación de Polkit activo.

```bash
sudo install -D -o root -g root -m 0755 tools/lectores/autorizar-dispositivo.py /usr/local/libexec/tienda-autorizar-lector
php artisan tienda:iniciar
```

1. Conecta el lector o su receptor USB a cualquier puerto y abre **Lectores USB** como administrador. Elige **Autorizar dispositivo**. Si el lector ya está activo con un permiso anterior, desactívalo primero.
2. Confirma el diálogo de Linux en el escritorio de la PC de caja. El asistente crea una regla para el equipo elegido. Si el gestor indica que falta permiso, reconecta el equipo o verifica que el adaptador corre en la sesión gráfica activa.
3. Pulsa **Probar lector**, escanea un código y confirma **Activar lector**. Puedes añadirlo como segundo lector o reemplazar otro. El escaneo de prueba no registra una venta.

Si el equipo tiene un número de serie USB estable, Linux conserva el permiso al cambiarlo de puerto. Para los equipos sin número de serie, la regla usa fabricante, modelo y ubicación USB. En otro puerto los puedes autorizar de nuevo desde el gestor. Dos receptores del mismo modelo que no tienen número de serie se distinguen por su ubicación.

El permiso dura más que la sesión del navegador. Cada regla se guarda como `/etc/udev/rules.d/71-tienda-lector-*.rules`. Desactivar un lector en el gestor detiene su captura. Para retirar también el permiso local, elimina la regla concreta como administrador, ejecuta `sudo udevadm control --reload-rules` y reconecta el equipo. El acceso concedido por `uaccess` corresponde a la sesión local activa.

## Preparar puertos para reemplazos

En la sesión gráfica de la caja, conecta únicamente lectores a los puertos USB que quieras dedicar. Usa el listado desde la raíz del proyecto.

```bash
.venv/bin/python tools/lectores/capturar.py --listar
```

Copia el valor `puerto_usb` de cada lector. Para identificar cuál es cada uno, desconecta solo ese lector y repite el listado. Etiqueta físicamente los puertos. El siguiente comando recibe los valores del listado, separados por espacios. Puedes pasar uno para el lector por cable y otro para el receptor inalámbrico, si el receptor se anuncia como teclado USB.

```bash
bash tools/lectores/configurar-puertos.sh PUERTO_DEL_LECTOR PUERTO_DEL_RECEPTOR
```

El script instala una regla `udev` para los puertos indicados. En el escritorio invoca Polkit si está disponible. En la terminal usa `sudo`. Copia la línea `LECTORES_PUERTOS_USB=...` que imprime a `.env`, reconecta los lectores y reinicia `php artisan tienda:iniciar`. El acceso que concede `uaccess` corresponde a la sesión local activa. Este procedimiento se realiza al preparar los puertos de caja.

Para dar de alta un lector o reemplazar otro, conecta el equipo al puerto dedicado y abre **Lectores USB → Probar lector**. Escanea un código en los 45 segundos siguientes. La prueba muestra el código sin vender. Elige si vas a añadir otro lector o reemplazar uno existente, y pulsa **Activar lector**. El reemplazo desactiva el anterior y libera su reserva, conservando sus registros históricos. Los permisos por ruta de instalaciones anteriores siguen disponibles.

Si el gestor muestra **Falta permiso de Linux**, comprueba que el adaptador y el escritorio se ejecutan con la misma cuenta y que se reconectó el dispositivo al puerto preparado. Para retirar los permisos concedidos por esta guía, elimina `/etc/udev/rules.d/71-tienda-puertos-usb.rules` como administrador, recarga las reglas y reconecta los dispositivos. Al volver a ejecutar el script, indica todos los puertos de caja que deseas conservar.

## Uso en caja

Ventas, Compras y Productos pueden reservar un lector disponible de forma exclusiva. Al seguir un enlace en la misma pestaña, la pantalla espera la confirmación de que Laravel soltó el lector antes de abrir el destino. Al cerrar la pestaña se solicita la liberación en segundo plano. La reserva vence en 45 segundos si se pierde la conexión. Fuera de una reserva, Laravel registra una unidad por cada código de una presentación activa, con el UUID de la lectura para evitar duplicados. La venta queda pendiente de cobro, incluso si toda la interfaz está cerrada. El código sin una presentación activa no genera venta.

La atribución usa la cuenta asignada al lector. El administrador que vincula un lector nuevo queda asignado inicialmente. Para un lector existente, abre su ficha en **Lectores USB**, marca **Atribuir a mi cuenta las ventas automáticas de este lector** y guarda. Si hay una sola cuenta activa, se usa esa cuenta para lectores aún sin asignar. Cuando hay varias, la asignación es necesaria. Las lecturas históricas pendientes no se reprocesan al habilitar este flujo.

## Piloto en el equipo Linux

1. Crear un entorno Python local e instalar las dependencias de `tools/lectores/requirements.txt`. El adaptador usa `pyudev` para detectar y `evdev` para capturar.
2. Configurar el secreto privado `LECTORES_TOKEN_LOCAL` en `.env`. El comando de arranque lo comparte con el adaptador. El endpoint de detección y captura requiere conexión de loopback.
3. Ejecutar el adaptador con una cuenta sin privilegios. Para detección no se requiere abrir dispositivos de entrada. Conceder lectura únicamente a los nodos de los lectores aprobados mediante la configuración del sistema que autorice el usuario. Evitar permisos generales sobre todos los eventos de entrada.
4. Abrir el gestor y vincular un escáner. Probar detección, reserva, lectura, parada y reinicio antes de habilitar el segundo. Verificar que el teclado principal siga funcionando y que los códigos no lleguen al escritorio mientras el adaptador mantenga la captura.
5. Tras completar el piloto, adaptar `tools/lectores/lector-usb.service.example` a las rutas y cuenta del despliegue. La instalación del servicio y los permisos del sistema quedan pendientes de autorización.

```sh
php artisan tienda:iniciar
```

Para verificar qué equipos detecta Linux, ejecuta el siguiente comando antes y después de desenchufar únicamente el lector. La lista se obtiene sin abrir nodos de entrada ni conectar con Laravel.

```sh
python tools/lectores/capturar.py --listar
```

El lector dedicado de este servidor se identifica como `f219`. La ruta del lector se guarda en `LECTORES_TECLADOS_PERMITIDOS`. El comando inicia Laravel y el adaptador en la misma terminal, vuelve a iniciar el adaptador si el proceso termina y detiene ambos con Ctrl+C. La opción `--port` configura el puerto de Laravel y del adaptador. Con el comando en ejecución, abre **Lectores USB** como administrador y pulsa **Vincular** en `f219`. El teclado de trabajo se puede guardar inactivo. Escanea una presentación activa desde otra pantalla con el lector libre y comprueba después que la venta quedó registrada y pendiente de cobro.

[pyudev](https://pyudev.readthedocs.io/en/latest/) · [Captura exclusiva de evdev](https://python-evdev.readthedocs.io/en/stable/tutorial.html#getting-exclusive-access-to-a-device)
