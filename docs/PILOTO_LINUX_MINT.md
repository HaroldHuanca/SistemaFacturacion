# Piloto de caja en Linux Mint 22.3

Para usar los artículos del local, importa el respaldo privado después de preparar la base y crear el administrador. [Importación del catálogo histórico](IMPORTAR_CATALOGO_PILOTO.md).

Usa una copia del proyecto y una base vacía dedicada al piloto. Las pruebas usan productos ficticios. El piloto arranca en la propia PC y permite verificar la caja, las compras, el inventario, el lector y la voz. La pantalla Ventas guarda operaciones comerciales. La emisión de comprobantes queda pendiente.

## 1. Desde una PC recién instalada

Abre **Terminal** con Ctrl+Alt+T. Ejecuta los bloques en orden y detente si alguno informa un error. Los comandos con `sudo` piden la contraseña de tu cuenta Linux y la terminal no muestra caracteres al escribirla. Esta etapa descarga paquetes y modelos por internet. Una vez instalados, el piloto de caja opera localmente.

```bash
cat /etc/os-release
dpkg --print-architecture
sudo apt update
sudo apt install ca-certificates curl git unzip xz-utils openssl mariadb-server mariadb-client python3-venv python3-dev build-essential acl pipewire-bin alsa-utils
sudo systemctl enable --now mariadb
systemctl is-active mariadb
```

Para Mint 22.3, comprueba que el archivo muestra la base Ubuntu `noble` y que MariaDB responde `active`. El bloque de Node contempla `amd64` y `arm64`.

### PHP 8.4 y Composer 2

El PHP 8.3 de Noble queda por debajo del mínimo de `composer.lock`. Este procedimiento usa el repositorio externo de DEB.SURY.ORG para **Ubuntu Noble**. Utiliza la suite `noble` aunque la versión de Mint se llame `zena`. Si ya configuraste una fuente PHP, compruébala primero con `apt-cache policy php8.4-cli`.

```bash
curl -fL https://packages.sury.org/debsuryorg-archive-keyring.deb -o /tmp/tienda-sury-keyring.deb &&
sudo dpkg -i /tmp/tienda-sury-keyring.deb &&
printf '%s\n' 'Types: deb' 'URIs: https://packages.sury.org/php/' 'Suites: noble' 'Components: main' 'Signed-By: /usr/share/keyrings/debsuryorg-archive-keyring.gpg' |
  sudo tee /etc/apt/sources.list.d/tienda-php.sources
sudo apt update
apt-cache policy php8.4-cli
sudo apt install php8.4-cli php8.4-mysql php8.4-sqlite3 php8.4-xml php8.4-mbstring php8.4-bcmath php8.4-curl php8.4-zip
sudo update-alternatives --set php /usr/bin/php8.4
php -v
php --ini
php -r 'foreach (["pdo_mysql","pdo_sqlite","dom","mbstring","pcntl"] as $e) { if (!extension_loaded($e)) { fwrite(STDERR,"Falta $e\n"); exit(1); } } exit(defined("PASSWORD_ARGON2ID") ? 0 : 1);'
```

Para instalar Composer en tu cuenta, verifica primero la suma publicada del instalador:

```bash
(
  set -e
  temporal=$(mktemp -d)
  mkdir -p "$HOME/.local/bin"
  cd "$temporal"
  curl -fsSLo composer-setup.php https://getcomposer.org/installer
  firma=$(curl -fsSL https://composer.github.io/installer.sig)
  printf '%s  %s\n' "$firma" composer-setup.php | sha384sum -c -
  php composer-setup.php --2 --install-dir="$HOME/.local/bin" --filename=composer
)
```

### Node.js 22 y npm

Node incluye npm. Instala el binario oficial en tu cuenta. El bloque elige la descarga para la arquitectura y comprueba su SHA-256 antes de extraerla.

```bash
(
  set -e
  case "$(dpkg --print-architecture)" in
    amd64) arquitectura=x64 ;;
    arm64) arquitectura=arm64 ;;
    *) echo "Arquitectura sin binario configurado para este piloto"; exit 1 ;;
  esac
  temporal=$(mktemp -d)
  cd "$temporal"
  origen=https://nodejs.org/dist/latest-v22.x
  curl -fsSLO "$origen/SHASUMS256.txt"
  archivo=$(awk -v sufijo="-linux-$arquitectura.tar.xz" 'index($2,sufijo) {print $2; exit}' SHASUMS256.txt)
  test -n "$archivo"
  curl -fsSLO "$origen/$archivo"
  awk -v nombre="$archivo" '$2==nombre' SHASUMS256.txt | sha256sum -c -
  mkdir -p "$HOME/.local/node22"
  tar -xJf "$archivo" --strip-components=1 -C "$HOME/.local/node22"
)
linea='export PATH="$HOME/.local/node22/bin:$HOME/.local/bin:$PATH"'
grep -Fxq "$linea" ~/.bashrc || printf '\n%s\n' "$linea" >> ~/.bashrc
export PATH="$HOME/.local/node22/bin:$HOME/.local/bin:$PATH"
hash -r
command -v php composer node npm
composer --version
node --version
npm --version
```

En otra terminal Bash, repite las comprobaciones de versión. Debes ver PHP 8.4, Composer 2 y Node 22.12 o posterior, con `node` bajo `~/.local/node22/bin`. Si aparece Node 18, ejecuta `source ~/.bashrc` y `hash -r`.

### Clonar y compilar

En GitHub, copia la URL desde **Code**. Si el repositorio es privado, autentica la cuenta con acceso al clon. Si ya tienes una copia, entra a esa carpeta y omite `git clone`. Ejecuta el resto desde la raíz, donde están `artisan` y `composer.json`.

```bash
cd ~
git clone URL_DEL_REPOSITORIO SistemaFacturacion
cd ~/SistemaFacturacion
composer install
composer check-platform-reqs
npm ci
npm run build
```

Deberías ver la verificación de plataforma sin extensiones faltantes y un mensaje de compilación de Vite. [Linux Mint](https://linuxmint.com/rel_zena.php) · [Repositorio PHP](https://packages.sury.org/php/README.txt) · [Instalador de Composer](https://getcomposer.org/doc/faqs/how-to-install-composer-programmatically.md) · [Node.js](https://nodejs.org/es/download)

## 2. Crear la base aislada y habilitar la caja

Desde la terminal ejecuta `sudo mariadb`. En la consola que muestra `MariaDB [(none)]>`, crea la base `tienda_piloto` y dos cuentas locales. Sustituye ambos marcadores de contraseña por valores distintos que elijas para el piloto.

```sql
CREATE DATABASE tienda_piloto CHARACTER SET utf8mb4 COLLATE utf8mb4_spanish_ci;
CREATE USER 'tienda_piloto_migracion'@'127.0.0.1' IDENTIFIED BY 'CAMBIAR_CLAVE_MIGRACION';
CREATE USER 'tienda_piloto_app'@'127.0.0.1' IDENTIFIED BY 'CAMBIAR_CLAVE_APLICACION';
GRANT ALL PRIVILEGES ON tienda_piloto.* TO 'tienda_piloto_migracion'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE, SHOW VIEW ON tienda_piloto.* TO 'tienda_piloto_app'@'127.0.0.1';
EXIT;
```

Si la base o las cuentas ya existen, revisa `SHOW DATABASES;` y `SHOW GRANTS FOR 'tienda_piloto_app'@'127.0.0.1';` en la consola SQL. Conserva la base, sus credenciales y la cuenta de migración que es dueña de las rutinas. El piloto anterior del informe usaba el puerto 33307. Mantén su `.env` si vas a reanudarlo. Los pasos de instalación nueva usan el puerto 3306.

Desde la raíz del proyecto, abre `.env` con Nano. Guarda con Ctrl+O y Enter, y sal con Ctrl+X.

```bash
test -f .env || cp .env.example .env
nano .env
```

En el editor, ajusta estas líneas y sustituye el marcador por la clave de aplicación:

```dotenv
APP_ENV=local
APP_DEBUG=false
DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=tienda_piloto
DB_USERNAME=tienda_piloto_app
DB_PASSWORD="CAMBIAR_CLAVE_APLICACION"
```

Comprueba la conexión. El cliente pide la clave de aplicación y debe mostrar `tienda_piloto` y la versión del servidor.

```bash
mariadb -h 127.0.0.1 -P 3306 -u tienda_piloto_app -p tienda_piloto -e 'SELECT DATABASE(), VERSION();'
if grep -q '^APP_KEY=$' .env; then php artisan key:generate; fi
read -rsp 'Clave de migración: ' clave_migracion; printf '\n'
DB_USERNAME=tienda_piloto_migracion DB_PASSWORD="$clave_migracion" php artisan migrate
unset clave_migracion
php artisan acceso:crear-administrador
php artisan tienda:cargar-datos-piloto --base=tienda_piloto
php artisan test
php artisan tienda:iniciar --sin-lectores --sin-voz
```

Abre `http://127.0.0.1:8000/acceso` e inicia sesión con la cuenta que acabas de crear. El comando de carga comprueba el esquema configurado y habilita `web-caja-principal`. También carga un cliente y un proveedor ficticios y abre 100 unidades base por producto con un mínimo de 50 y un movimiento inicial. Puedes volver a ejecutarlo para verificar la carga. Las filas existentes conservan su stock y sus cambios.

| Busca por descripción o código interno | Presentación | Código de barras de prueba | Precio |
| --- | --- | --- | --- |
| Agua ficticia / `PILOTO-AGUA` | Botella | `2000000000015` | S/ 2.50 |
| Agua ficticia / `PILOTO-AGUA` | Paquete de 6 | `2000000000022` | S/ 13.50 |
| Agua ficticia 600ml / `PILOTO-AGUA-600` | unitaria | `2000000000046` | S/ 2.80 |
| Agua ficticia 600ml / `PILOTO-AGUA-600` | paquete de 6 unidades | `2000000000053` | S/ 15.00 |
| Arroz ficticio / `PILOTO-ARROZ` | Kilogramo | `2000000000039` | S/ 5.40 |
| Manzana ficticia / `PILOTO-MANZANA` | Kilogramo | — | S/ 6.80 |
| Galletas ficticias / `PILOTO-GALLETA` | Paquete | — | S/ 1.00 |

## 3. Probar el lector y los anuncios

Detén el arranque básico con Ctrl+C. Prepara el entorno de Python desde el clon:

```sh
python3 -m venv .venv
.venv/bin/python -m pip install -r tools/lectores/requirements.txt
.venv/bin/python tools/lectores/capturar.py --listar
```

### Permiso persistente del f219

Primero deja el adaptador detenido. Ejecuta `--listar` antes y después de desconectar solo el lector, y copia la ruta que desaparece. La ruta de abajo es la observada para el f219 del piloto. Sustitúyela si la lista muestra otra.

```bash
lector=/dev/input/by-id/usb-a564_f219-event-kbd
test -c "$lector" && udevadm info --query=property --name="$lector" |
  awk -F= '/^ID_(VENDOR_ID|MODEL_ID|PATH|INPUT_KEYBOARD)=/ { print }'
openssl rand -hex 32
nano .env
```

Copia el valor aleatorio en `LECTORES_TOKEN_LOCAL` si todavía está vacío. Escribe la ruta comprobada en `LECTORES_TECLADOS_PERMITIDOS`. Para la prueba inicial puedes dar a tu cuenta permiso de lectura solo sobre ese nodo. Esa ACL puede desaparecer al reconectar.

```bash
sudo setfacl -m "u:$(id -un):r" "$(readlink -f "$lector")"
test -r "$lector" && echo 'Lectura del nodo disponible'
```

Para mantener el permiso tras reconectar, este bloque instala una regla `uaccess` limitada al f219, a su interfaz de teclado y al puerto físico donde lo identificaste. La regla concede acceso a la sesión local activa. Ejecuta el bloque solo con el lector conectado. Si cambias de puerto USB, repite la identificación.

```bash
(
  set -e
  propiedades=$(udevadm info --query=property --name="$lector")
  printf '%s\n' "$propiedades" | grep -Fxq 'ID_VENDOR_ID=a564'
  printf '%s\n' "$propiedades" | grep -Fxq 'ID_MODEL_ID=f219'
  printf '%s\n' "$propiedades" | grep -Fxq 'ID_INPUT_KEYBOARD=1'
  puerto=$(printf '%s\n' "$propiedades" | sed -n 's/^ID_PATH=//p')
  printf '%s\n' "$puerto" | grep -Eq '^[A-Za-z0-9_.:+-]+$'
  printf 'SUBSYSTEM=="input", KERNEL=="event*", ENV{ID_INPUT_KEYBOARD}=="1", ENV{ID_VENDOR_ID}=="a564", ENV{ID_MODEL_ID}=="f219", ENV{ID_PATH}=="%s", TAG+="uaccess"\n' "$puerto" |
    sudo tee /etc/udev/rules.d/71-tienda-f219.rules
  sudo udevadm control --reload-rules
)
```

Desconecta y reconecta el f219 en el mismo puerto. Vuelve a ejecutar `test -r "$lector" && echo 'Lectura del nodo disponible'`. Para revertir la regla, ejecuta `sudo rm /etc/udev/rules.d/71-tienda-f219.rules`, recarga las reglas y reconecta el lector. Prueba el arranque después de iniciar sesión en el escritorio. La prueba de captura antes de iniciar sesión necesita una configuración de permisos y audio distinta.

### Instalar voces y verificar el sonido

Desde la raíz del proyecto:

```bash
.venv/bin/python -m pip install -r tools/audio/requirements.txt
mkdir -p .venv/voz/piper
voz_piper_url=https://huggingface.co/rhasspy/piper-voices/resolve/b955d4c0b44d917ff51af8cd5710545f874ccc54/es
for voz in es_AR/daniela/high/es_AR-daniela-high es_ES/sharvard/medium/es_ES-sharvard-medium es_ES/mls_10246/low/es_ES-mls_10246-low; do
  for extension in onnx onnx.json; do
    curl -fL "$voz_piper_url/$voz.$extension" -o ".venv/voz/piper/${voz##*/}.$extension" || break 2
  done
done
.venv/bin/python tools/audio/anunciar.py --modelo .venv/voz/piper/es_AR-daniela-high.onnx --muestra .venv/voz/piper/daniela.wav
.venv/bin/python tools/audio/anunciar.py --modelo .venv/voz/piper/es_ES-sharvard-medium.onnx --locutora 1 --muestra .venv/voz/piper/sharvard.wav
.venv/bin/python tools/audio/anunciar.py --modelo .venv/voz/piper/es_ES-mls_10246-low.onnx --muestra .venv/voz/piper/mls.wav
pw-play .venv/voz/piper/daniela.wav
php artisan tienda:iniciar
```

Debes oír una muestra y ver la dirección local del servidor. Ingresa como administrador, abre **Lectores USB** y vincula el f219. Al diagnosticar el lector antes de vender, déjalo sin vincular o desactívalo desde su ficha. Cuando confirmes que estás en la base ficticia, actívalo e imprime los EAN-13 del catálogo como barras para realizar el escaneo físico. Escribir sus dígitos en el buscador sirve para probar la búsqueda por código.

Después de reiniciar la PC, inicia sesión en Linux, abre una terminal en `~/SistemaFacturacion` y ejecuta `php artisan tienda:iniciar`. Ctrl+C detiene los procesos del piloto.

### Probar la caja

- Registra el agua por teclado, selecciona la fila y confirma **Pago recibido**. Comprueba la salida de una unidad en Inventario.
- Recibe una compra ficticia del proveedor de prueba y comprueba la entrada de stock. Usa el arroz para probar cantidades fraccionarias.
- Con el lector libre y el navegador cerrado, escanea un código del catálogo y luego un código desconocido. El primero debe aparecer como pendiente de cobro y anunciar su precio. El segundo debe emitir el aviso de error.
- Reserva el lector en **Ventas**, vuelve a **Ventas individuales** por el menú y comprueba que el siguiente código vuelve a registrarse en caja.

- Escribe `agua 600ml`. Las sugerencias muestran la presentación unitaria y el paquete. Escribe `agua 600ml paquete` para filtrar el paquete y pulsa Enter. La venta descuenta seis unidades base.

En el piloto anterior se aplicaron las migraciones en MariaDB 10.11.14. Sigue pendiente repetir toda la instalación desde un Mint limpio con captura física. [Informe del piloto](INFORME_PILOTO_LINUX_MINT.md)

## 4. Diagnóstico

| Síntoma | Qué revisar |
| --- | --- |
| Comando inexistente o versión antigua | Ejecuta `command -v php composer node npm`, `php -v` y `node -v`. Para Node y Composer, recarga `~/.bashrc` con `source ~/.bashrc`. |
| PHP sin extensiones | Ejecuta `php --ini`, `php -m` y `composer check-platform-reqs`. Verifica que los paquetes instalados correspondan al PHP activo. |
| MariaDB rechaza la conexión | Ejecuta `systemctl is-active mariadb`, `ss -ltn` y la prueba de conexión del paso 2 con las credenciales y puerto de tu `.env`. Para migrar usa la cuenta de migración. |
| Puerto 8000 ocupado | Ejecuta `ss -ltnp '( sport = :8000 )'`. Si necesitas mantener ese proceso, arranca con `php artisan tienda:iniciar --port=8001` y abre el puerto 8001 en el navegador. |
| HTTP 500 | Desde la raíz, ejecuta `tail -n 80 storage/logs/laravel.log`. Si falta la clave, verifica `APP_KEY`. Si es un error de tablas, revisa `php artisan migrate:status`. Comparte solo el código y un resumen del error, ocultando secretos y datos comerciales. |
| «Guardar inactivo» | Revisa la ruta autorizada en `.env` y reinicia el lanzador. `--listar` identifica el equipo y puede mostrar `permitido: false` porque no carga esa autorización. |
| Lector detectado que no captura | Comprueba `test -r "$lector"`, el estado activo del lector, la asignación de operador y que ninguna pantalla lo tenga reservado. Revisa la salida de la terminal del lanzador. |
| Sin voz | Ejecuta `pw-play .venv/voz/piper/daniela.wav` desde la misma cuenta que arranca Laravel y revisa la salida de audio del escritorio. |
