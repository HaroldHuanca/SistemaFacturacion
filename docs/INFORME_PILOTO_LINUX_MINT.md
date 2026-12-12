# Informe del piloto y solicitud de una guía desde cero para Linux Mint

**Para el equipo de desarrollo · 11 de diciembre de 2026**

Necesito instalar el sistema en una computadora con Linux Mint 22.3 recién instalado. El proyecto se desarrolla en otro entorno y en la PC de la tienda no puedo contar con las herramientas ni la configuración del equipo de desarrollo. No tengo experiencia instalando PHP, Composer, Node.js, npm ni MariaDB. Necesito poder seguir la [guía del piloto](PILOTO_LINUX_MINT.md) desde la primera terminal hasta registrar una venta ficticia con el lector.

Solicito que actualicen esa guía con **todos los comandos en orden, listos para copiar y pegar en la terminal de Linux Mint**. Indiquen en qué carpeta ejecutarlos, qué valores debo sustituir, cuándo se requiere mi contraseña de Linux, qué resultado debo ver y cómo proceder si falla un paso. Los enlaces de referencia ayudan, pero necesito que el procedimiento completo esté en el repositorio.

## Qué ocurrió en la PC del piloto

La PC ya tenía parte de las herramientas instaladas cuando se revisó. Esta experiencia permite identificar pasos que faltan, aunque todavía queda por validar la instalación desde un sistema limpio.

| Hallazgo | Solución aplicada en esta PC |
|---|---|
| PHP CLI 8.4.28 carecía de los controladores de MariaDB y SQLite y de extensiones XML. | Se extrajeron localmente los paquetes de PHP 8.4 para MySQL, SQLite, XML y BCMath. Se configuró `PHP_INI_SCAN_DIR` para cargarlos. |
| Composer 2.7.1 estaba instalado, pero faltaba `vendor/`. | Se ejecutaron `composer install` y `composer check-platform-reqs` con las extensiones habilitadas. |
| La terminal usaba Node.js 18.19.1. La guía pide una versión compatible a partir de 22.12. | Se instaló Node.js 22.24.0 dentro del proyecto, se ajustó el `PATH` de la sesión y se ejecutaron `npm ci` y `npm run build`. |
| Faltaba `.env` y la cuenta de Linux no tenía acceso administrativo a MariaDB. | Se creó la configuración local, se generaron las claves y se preparó una instancia aislada de MariaDB 10.11.14 en `127.0.0.1:33307`, con base `tienda_piloto` y cuentas separadas para migración y ejecución. Se aplicaron 11 migraciones. |
| Faltaba el entorno Python. | Se creó `.venv`, se instalaron los requisitos de lectores y audio, se descargaron tres voces y se generaron sus muestras WAV. La reproducción física queda pendiente de validación. |

**Estos ajustes son locales.** Un clon nuevo no incluye `.env`, los scripts de `.venv/`, las extensiones extraídas, las voces ni la base de datos. La instancia aislada guarda los datos en `storage/app/private/piloto/`. No borrar esa carpeta ni regenerar la clave de una instalación existente. El puerto 33307 fue una elección para aislar este piloto. La guía puede usar el servicio normal de MariaDB si explica cómo configurarlo y comprueba que el puerto coincide con `.env`.

## Por qué fallaba el lector f219

Hubo tres problemas independientes. Cada uno requiere una comprobación distinta.

### 1. Aparecía «Guardar inactivo»

Linux identifica el f219 como teclado USB. El adaptador lo detectaba, pero faltaba autorizar su ruta en `.env`. En este equipo se configuró únicamente el lector dedicado.

```dotenv
LECTORES_TECLADOS_PERMITIDOS=/dev/input/by-id/usb-a564_f219-event-kbd
```

En otra PC hay que comparar la lista de dispositivos antes y después de desconectar únicamente el lector. No autorizar el teclado de trabajo. El comando `--listar` usa una lista de permisos vacía en la implementación actual. Sirve para identificar la ruta, aunque muestre `permitido: false`. Después de cambiar `.env`, reiniciar el lanzador y comprobar la autorización en **Lectores USB**.

### 2. El servidor fallaba al guardar

El registro de Laravel mostraba `SQLSTATE[42S22]: Unknown column 'id_usuario' in 'WHERE'`. En `app/Modules/Lectores/Http/DispositivosLinuxController.php`, el método `registrar()` buscaba el usuario en `tbl_almacenes` y exigía que el estado del almacén coincidiera con el permiso del lector. Así, guardar un teclado inactivo también exigía un almacén inactivo.

Se corrigió la consulta para buscar **Tienda principal** activa. El usuario y el estado de autorización se asignan al registro de `tbl_dispositivos`. Se conservó el bloqueo transaccional. No se necesita una columna nueva ni una migración.

En `tests/Feature/ReaderAccessTest.php` se agregó una prueba de registro para ambos casos, permitido e inactivo. El equipo debe incorporar el controlador y la prueba junto con la documentación para que la corrección llegue a futuros clones.

### 3. Linux denegaba la lectura del dispositivo

La autorización de Laravel y el permiso de Linux son independientes. Se preparó un script local que verifica la identidad del f219 y solicita con `sudo setfacl` permiso de lectura para el usuario actual sobre ese dispositivo. El permiso es temporal y puede perderse al desconectar o reiniciar. Queda pendiente comprobar la captura física. La guía debe incluir una opción persistente y reversible limitada al lector, sin dar acceso a todos los teclados.

## Cómo reanudar este piloto concreto

Estos comandos dependen de los scripts locales creados en esta PC. Con el f219 conectado y la instancia anterior detenida con Ctrl+C, ejecutar desde la cuenta habitual de Linux.

```bash
cd ~/SistemaFacturacion
bash .venv/permitir-f219.sh && bash .venv/iniciar.sh
```

Mantener abierta la terminal. Entrar en [Acceso](http://127.0.0.1:8000/acceso) como administrador y abrir **Lectores USB**. Elegir **Vincular** para el f219 o abrir su ficha si ya existe. Para diagnosticar el servidor sin periféricos, detener el proceso y ejecutar `bash .venv/iniciar.sh --sin-lectores --sin-voz` desde la raíz del proyecto.

## Qué debe incluir la nueva guía de instalación

1. **PC recién instalada.** Explicar cómo abrir la terminal, identificar la versión de Mint y la arquitectura, actualizar los índices de paquetes, instalar los requisitos del sistema y comprobarlos. Distinguir las descargas que requieren internet de la operación posterior en LAN.
2. **PHP y Composer.** Dar una secuencia concreta para instalar una versión de PHP compatible con `composer.lock` y sus extensiones, incluida la configuración de la fuente de paquetes si hace falta. Incluir la instalación de Composer 2, la comprobación del PHP que usa la terminal y la solución a errores de extensiones faltantes.
3. **Node.js y npm.** Explicar cómo instalar ambos desde cero, seleccionar una versión compatible si ya existe Node 18, comprobar qué ejecutables están activos y repetir la comprobación al abrir otra terminal. Incluir la instalación de dependencias y la compilación de producción.
4. **Descarga y configuración.** Incluir Git, la URL de clonación o instrucciones para obtenerla, la carpeta de trabajo y las alternativas si el repositorio ya está descargado. Mostrar cómo crear, editar y guardar `.env` con un editor de terminal, generar secretos localmente y conservar configuraciones existentes.
5. **MariaDB.** Explicar instalación, arranque, comprobación del servicio, entrada y salida de la consola SQL, creación de la base vacía y de ambas cuentas, permisos y verificación de conexión. Separar los bloques Bash y SQL. Explicar qué hacer si ya existen la base o los usuarios sin borrar datos.
6. **Primer inicio.** Incluir migraciones, creación interactiva del administrador, carga del catálogo ficticio, pruebas aisladas y arranque básico. Aclarar que el catálogo necesita un administrador activo. Mostrar la URL, el resultado esperado y cómo detener y volver a iniciar el sistema después de reiniciar la PC.
7. **Lector y voz.** Incluir los comandos de instalación de Python, entorno virtual, dependencias, herramientas de permisos, identificación del lector, token, autorización de la ruta, permiso de Linux y vinculación. Añadir la instalación de voces, generación de muestras y prueba de sonido. Explicar cómo evitar que un escaneo genere una venta accidental durante el diagnóstico.
8. **Diagnóstico.** Incluir soluciones para comando inexistente, versión incorrecta, acceso denegado a MariaDB, puerto ocupado, error HTTP 500, «Guardar inactivo» y lector detectado que no captura. Indicar cómo consultar los registros sin compartir contraseñas, tokens ni datos comerciales.

Si se utilizan scripts auxiliares, incluirlos en el repositorio con instrucciones de ejecución y explicar qué modifican. Probarlos desde un clon limpio sin depender de rutas personales ni archivos ignorados por Git.

## Evidencia y criterio de cierre

En esta PC pasaron la compilación del frontend y las 24 pruebas de Laravel con 231 aserciones en SQLite en memoria. Las rutas `/acceso` y `/api/v1/health` respondieron HTTP 200. Con el adaptador en ejecución, Laravel recibió el f219 como permitido y el teclado principal como no permitido. Estas comprobaciones no acreditan una lectura física.

Para cerrar la guía, repetirla en Linux Mint 22.3 recién instalado con una cuenta normal. Después de reiniciar, verificar el inicio de sesión, la captura del f219 y el funcionamiento del teclado habitual. Con el catálogo ficticio y el lector libre, escanear una vez la botella de agua y comprobar una sola venta pendiente, una sola salida de inventario y el anuncio de precio. Confirmar el cobro y comprobar que el inventario no vuelve a descontarse. Registrar las versiones probadas y cualquier paso manual que todavía sea necesario.
