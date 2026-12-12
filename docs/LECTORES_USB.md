# Lectores USB en el servidor Linux

El módulo **Lectores USB** muestra los dispositivos que reporta el adaptador local. Por defecto se muestran los posibles escáneres y los teclados USB, incluidos los lectores antiguos que se identifican como teclado. La identificación usa metadatos de udev y requiere un dispositivo USB con interfaz de teclado, identidad estable y una ruta estable `/dev/input/by-id/...-event-kbd` o `/dev/input/by-path/...-event-kbd`. Se excluyen interfaces identificadas como ratón, panel táctil, pantalla táctil, mando o interruptor. La clasificación por fabricante y nombre puede ser incompleta.

**Detectar** un equipo no abre el dispositivo. El administrador puede guardar un teclado sin autorización local como inactivo. Para capturar un equipo, debe vincularlo como lector dedicado o activarlo después de autorizar su ruta. Un teclado genérico requiere además autorización explícita de su ruta en el servidor mediante `--permitir-teclado`. Usar este parámetro solo para un escáner que udev presenta como teclado. No ofrecer el teclado habitual como lector.

Al iniciar, el adaptador vuelve a detectar dispositivos y solicita los vínculos activos en BD. Antes de abrir captura exclusiva verifica la identidad, el descriptor y las teclas esperadas. Si el dispositivo se desactiva, se desconecta, falla la conexión con Laravel o se detiene el adaptador, se cierra el descriptor y se libera la captura. Al salir abruptamente del proceso el sistema operativo cierra el descriptor. Mientras el adaptador no tiene la captura, las teclas pueden volver a llegar al escritorio. Durante ese intervalo evita escanear.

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
