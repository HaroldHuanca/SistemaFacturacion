# Piloto de caja en Arch Linux

Para usar los artículos del local, importa el respaldo privado después de preparar la base y crear el administrador. [Importación del catálogo histórico](IMPORTAR_CATALOGO_PILOTO.md).

Esta guía parte de un Arch Linux **x86_64** instalado, con una cuenta normal que puede usar `sudo`. Ejecuta los bloques en Bash. Instalar paquetes, clonar y descargar voces requiere internet. Las pruebas de caja se hacen después en la propia PC con una base ficticia y el servidor en `127.0.0.1`. La pantalla Ventas registra operaciones comerciales. La emisión de comprobantes queda pendiente.

## 1. Instalar los paquetes

Los comandos con `sudo` pueden pedir tu contraseña de Linux. La terminal deja el campo en blanco mientras la escribes.

```bash
uname -m
sudo pacman -Syu --needed git curl unzip openssl base-devel php php-sqlite composer nodejs npm mariadb python python-pip acl firefox nano
php -v
composer --version
node --version
npm --version
mariadb --version
python --version
```

Espera **PHP 8.4.1 o posterior dentro de 8.x** y una versión de Node compatible con Vite 8, por ejemplo **22.12 o posterior**. Arch instala el PHP y Node vigentes desde sus repositorios. Si acabas de actualizar el kernel, reinicia antes de probar hardware. [PHP en Arch](https://wiki.archlinux.org/title/PHP) · [Node.js en Arch](https://archlinux.org/packages/extra/x86_64/nodejs/) · [Requisitos de Vite 8](https://vite.dev/blog/announcing-vite8#node-js-support)

Activa los controladores de PHP que falten. El bloque solo añade los módulos que todavía no se cargan y funciona al repetirlo:

```bash
php --ini
for modulo in pdo_mysql pdo_sqlite; do
  if ! php -m | grep -Fxq "$modulo"; then
    printf 'extension=%s\n' "$modulo" | sudo tee -a /etc/php/conf.d/90-tienda.ini
  fi
done
php -r 'foreach (["pdo_mysql","pdo_sqlite","dom","mbstring","pcntl"] as $e) { if (!extension_loaded($e)) { fwrite(STDERR,"Falta $e\n"); exit(1); } } if (!defined("PASSWORD_ARGON2ID")) { fwrite(STDERR,"Falta Argon2id\n"); exit(1); } echo "Extensiones de caja disponibles\n";'
```

`pdo_mysql` permite usar MariaDB y `pdo_sqlite` permite correr las pruebas aisladas. En Arch ambas extensiones se cargan desde la configuración indicada por `php --ini`. [Paquete php-sqlite](https://archlinux.org/packages/extra/x86_64/php-sqlite/)

## 2. Clonar y compilar

Copia la URL desde **Code** en el repositorio. Para un repositorio privado usa una cuenta con acceso. Ejecuta los siguientes pasos desde el directorio que contiene `artisan`. Si ya tienes un clon, entra a él y omite el comando `git clone`.

```bash
cd ~
git clone URL_DEL_REPOSITORIO SistemaFacturacion
cd ~/SistemaFacturacion
composer install
composer check-platform-reqs
npm ci
npm run build
```

Composer debe verificar la plataforma y Vite debe indicar que compiló. Para el piloto, Laravel sirve los archivos compilados. La única terminal que se deja abierta al probar es la del lanzador de la tienda.

## 3. Crear el piloto en MariaDB

En una PC recién instalada, inicializa MariaDB una vez. Comprueba el directorio de datos antes de hacerlo:

```bash
if sudo test -d /var/lib/mysql/mysql; then
  echo 'MariaDB ya está inicializado'
else
  sudo mariadb-install-db --user=mysql --basedir=/usr --datadir=/var/lib/mysql
fi
```

En una máquina dedicada a este piloto, limita MariaDB a su socket local y arranca el servicio:

```bash
printf '[mariadb]\nskip-networking\n' | sudo tee /etc/my.cnf.d/90-tienda-local.cnf
sudo systemctl enable mariadb.service
sudo systemctl restart mariadb.service
systemctl is-active mariadb.service
sudo mariadb -Nse 'SELECT @@socket, @@skip_networking;'
```

El servicio debe responder `active`. Guarda la ruta del socket que imprime la consulta. La segunda columna debe indicar `1`. Si el equipo ya alberga otros servicios que usan MariaDB por TCP, conserva su configuración y prepara el piloto en una instancia separada. [Inicialización y acceso local de MariaDB en Arch](https://wiki.archlinux.org/title/MariaDB)

Abre la consola con `sudo mariadb`. En el indicador `MariaDB [(none)]>`, pega el bloque SQL después de sustituir las dos contraseñas de ejemplo por claves distintas elegidas para el piloto. Si la base o alguna cuenta ya existe, revisa `SHOW DATABASES;` y `SHOW GRANTS FOR 'tienda_piloto_app'@'localhost';`. Conserva la base anterior y sus claves.

```sql
CREATE DATABASE tienda_piloto CHARACTER SET utf8mb4 COLLATE utf8mb4_spanish_ci;
CREATE USER 'tienda_piloto_migracion'@'localhost' IDENTIFIED BY 'CAMBIAR_CLAVE_MIGRACION';
CREATE USER 'tienda_piloto_app'@'localhost' IDENTIFIED BY 'CAMBIAR_CLAVE_APLICACION';
GRANT ALL PRIVILEGES ON tienda_piloto.* TO 'tienda_piloto_migracion'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE, SHOW VIEW ON tienda_piloto.* TO 'tienda_piloto_app'@'localhost';
EXIT;
```

Vuelve a la raíz del proyecto, conserva `.env` si ya existe y ábrelo en Nano. Guarda con Ctrl+O y Enter y sal con Ctrl+X.

```bash
test -f .env || cp .env.example .env
chmod 600 .env
nano .env
```

Configura estos valores. En `DB_SOCKET` pon la ruta que devolvió MariaDB. Usa la contraseña de aplicación en `DB_PASSWORD`.

```dotenv
APP_ENV=local
APP_DEBUG=false
APP_URL=http://127.0.0.1:8000
DB_CONNECTION=mariadb
DB_HOST=localhost
DB_SOCKET=/run/mysqld/mysqld.sock
DB_DATABASE=tienda_piloto
DB_USERNAME=tienda_piloto_app
DB_PASSWORD="CAMBIAR_CLAVE_APLICACION"
```

```bash
socket_tienda=$(sudo mariadb -Nse 'SELECT @@socket;')
mariadb --socket="$socket_tienda" -u tienda_piloto_app -p tienda_piloto -e 'SELECT DATABASE(), VERSION();'
if grep -q '^APP_KEY=$' .env; then php artisan key:generate; fi
read -rsp 'Clave de migración: ' clave_migracion
printf '\n'
DB_USERNAME=tienda_piloto_migracion DB_PASSWORD="$clave_migracion" php artisan migrate
unset clave_migracion
php artisan acceso:crear-administrador
php artisan tienda:cargar-datos-piloto --base=tienda_piloto
php artisan test
```

La consulta debe mostrar `tienda_piloto`. La creación del administrador es interactiva. La primera carga crea **cinco productos** y habilita la caja web. Las pruebas automatizadas usan SQLite en memoria. Puedes repetir la carga ficticia y el stock ya utilizado conserva su saldo. Conserva la cuenta de migración como dueña de las rutinas almacenadas.

## 4. Verificar la caja básica

```bash
php artisan tienda:iniciar --sin-lectores --sin-voz
```

En otra terminal, `curl -fsS http://127.0.0.1:8000/api/v1/health` debe devolver `{"status":"ok"}`. Abre [Acceso](http://127.0.0.1:8000/acceso) en Firefox e inicia sesión con el administrador.

1. Busca `agua 600ml` en **Ventas individuales**. Deben aparecer **unitaria** a S/ 2.80 y **paquete de 6 unidades** a S/ 15.00.
2. Registra un paquete y comprueba que queda pendiente de cobro y que Inventario pasa de 100 a 94 unidades. Confirma **Pago recibido** y comprueba que queda en 94.
3. En **Compras**, recibe una entrada ficticia con el proveedor del piloto y comprueba el movimiento de entrada. Puedes usar el arroz para probar cantidades fraccionarias.
4. Detén el lanzador con Ctrl+C antes de habilitar el lector.

## 5. Habilitar el lector y el sonido

Desde la raíz del proyecto, crea el entorno Python e instala las dependencias del lector:

```bash
python -m venv .venv
.venv/bin/python -m pip install -r tools/lectores/requirements.txt -r tools/audio/requirements.txt
.venv/bin/python tools/lectores/capturar.py --listar
openssl rand -hex 32
nano .env
```

Identifica el f219 ejecutando `--listar` con el lector conectado y tras desconectar solo ese lector. Escribe en `LECTORES_TOKEN_LOCAL` el valor aleatorio generado, si aún está vacío. Si aparece como teclado, pon solo la ruta identificada en `LECTORES_TECLADOS_PERMITIDOS`. Por ejemplo:

```dotenv
LECTORES_TECLADOS_PERMITIDOS=/dev/input/by-id/usb-a564_f219-event-kbd
```

Para conceder permiso temporal de lectura al usuario actual, sustituye la ruta si difiere. El permiso se aplica al nodo físico seleccionado:

```bash
lector=/dev/input/by-id/usb-a564_f219-event-kbd
test -c "$lector" && sudo setfacl -m "u:$(id -un):r" "$(readlink -f "$lector")"
test -r "$lector" && echo 'El lector se puede abrir desde esta cuenta'
```

La ACL temporal puede perderse al reconectar. Para el f219 puedes usar la regla `udev` acotada al dispositivo y puerto que se documenta para Linux Mint. Los comandos de esa regla usan `udevadm` y funcionan desde la sesión local activa. [Permiso persistente del f219](PILOTO_LINUX_MINT.md#permiso-persistente-del-f219)

En un escritorio Arch nuevo, instala PipeWire. Ejecuta los comandos `systemctl --user` desde la misma cuenta y sesión gráfica que usará la caja:

```bash
sudo pacman -Syu --needed pipewire-audio wireplumber alsa-utils
systemctl --user start pipewire.socket wireplumber.service
wpctl status
pw-play public/audio/error-caja.wav
```

Debes escuchar el aviso de error. Si `wpctl status` muestra varias salidas, verifica que el altavoz que quieres usar sea el predeterminado. Para descargar los modelos e instalar las muestras del selector, sigue los comandos de voz del proyecto. [Instalación de modelos y muestras](INTERFAZ_CAJA.md#voz-de-caja) · [PipeWire en Arch](https://wiki.archlinux.org/title/PipeWire)

Arranca de nuevo con `php artisan tienda:iniciar`. Desde **Lectores USB**, vincula el f219 o actívalo si ya existe. En el encabezado, verifica que **Voz de caja → Escuchar** reproduce una muestra de la voz elegida.

1. Con el lector libre y el navegador cerrado, escanea el EAN-13 ficticio `2000000000046` de la presentación unitaria. Al volver a abrir la caja, comprueba que quedó una venta pendiente y que se descontó una unidad. El servidor debe anunciar el precio incluso con el navegador cerrado.
2. Escanea un código fuera del catálogo y comprueba que se oye el aviso de error y no se crea una venta.
3. Reserva el lector en **Ventas**, vuelve a **Ventas individuales** por el menú y verifica que la siguiente lectura se registra en caja.
4. Después de reiniciar la PC, inicia sesión en el escritorio, comprueba el permiso del lector y ejecuta desde el clon `php artisan tienda:iniciar`.

## 6. Diagnóstico

| Síntoma | Comprobación |
| --- | --- |
| Laravel informa que falta un controlador de base de datos | Revisa `php --ini`, `php -m` y la salida de `composer check-platform-reqs`. |
| MariaDB no arranca | Revisa `sudo journalctl -u mariadb.service -n 50 --no-pager` y comprueba si el directorio fue inicializado. |
| MariaDB rechaza la conexión | Compara `DB_SOCKET` con `sudo mariadb -Nse 'SELECT @@socket;'`. Comprueba la conexión con `mariadb --socket="$socket_tienda" -u tienda_piloto_app -p tienda_piloto`. |
| HTTP 500 | Ejecuta `tail -n 80 storage/logs/laravel.log` desde la raíz. Antes de compartir el diagnóstico, oculta tokens, claves y datos del negocio. |
| Puerto 8000 ocupado | Ejecuta `ss -ltnp '( sport = :8000 )'`. Si el otro proceso debe seguir activo, usa `php artisan tienda:iniciar --port=8001`. |
| Aparece «Guardar inactivo» | Comprueba `LECTORES_TECLADOS_PERMITIDOS` y reinicia el lanzador. `--listar` sirve para identificar el equipo. |
| Lector detectado sin capturar | Comprueba que el lector está activo, tiene operador asignado si hay varias cuentas y que `test -r "$lector"` pasa. Revisa si otra pantalla lo tiene reservado. |
| Muestras audibles en el navegador, sin anuncios en la caja | Prueba `pw-play public/audio/error-caja.wav` en la misma cuenta y sesión que ejecuta `tienda:iniciar`. |
