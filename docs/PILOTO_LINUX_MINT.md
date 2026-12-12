# Piloto de caja en Linux Mint 22.3

Usa una copia del proyecto y una base vacía dedicada al piloto. Las pruebas usan productos ficticios. El piloto arranca en la propia PC y permite verificar la caja, las compras, el inventario, el lector y la voz. La pantalla Ventas sigue simulando el comprobante.

## 1. Preparar el equipo y clonar

Instala Git, Composer 2, MariaDB, PHP CLI y Node.js. En Ubuntu Noble se puede instalar MariaDB y las herramientas de Python y audio desde los repositorios del sistema:

```sh
sudo apt update
sudo apt install git curl unzip mariadb-server python3-venv python3-dev build-essential pipewire-bin alsa-utils
sudo systemctl enable --now mariadb
```

Prepara **PHP 8.4.1 o superior dentro de la rama 8.x** desde una fuente mantenida para tu equipo. El PHP 8.3 de la base Noble queda por debajo de lo que pide el `composer.lock`. Habilita `pdo_mysql`, `pdo_sqlite`, `mbstring`, XML/DOM, `pcntl` para el lanzador y el soporte de Argon2id. Composer comprobará las demás extensiones. Usa Node.js 22.12 o superior de una rama compatible con Vite 8.

```sh
git clone URL_DEL_REPOSITORIO SistemaFacturacion
cd SistemaFacturacion
php -v
php -r 'exit(extension_loaded("pdo_mysql") && extension_loaded("pcntl") && defined("PASSWORD_ARGON2ID") ? 0 : 1);'
composer install
composer check-platform-reqs
node --version
npm ci
npm run build
```

[Linux Mint 22.3](https://linuxmint.com/rel_zena.php) · [Versiones de Node.js](https://nodejs.org/es/download) · [Composer](https://getcomposer.org/download/) · [Requisitos de Vite 8](https://vite.dev/blog/announcing-vite8#node-js-support)

## 2. Crear la base aislada y habilitar la caja

En `sudo mariadb`, crea la base `tienda_piloto` y dos cuentas locales. Sustituye ambos marcadores de contraseña por valores distintos que elijas para el piloto.

```sql
CREATE DATABASE tienda_piloto CHARACTER SET utf8mb4 COLLATE utf8mb4_spanish_ci;
CREATE USER 'tienda_piloto_migracion'@'127.0.0.1' IDENTIFIED BY 'CAMBIAR_CLAVE_MIGRACION';
CREATE USER 'tienda_piloto_app'@'127.0.0.1' IDENTIFIED BY 'CAMBIAR_CLAVE_APLICACION';
GRANT ALL PRIVILEGES ON tienda_piloto.* TO 'tienda_piloto_migracion'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE, SHOW VIEW ON tienda_piloto.* TO 'tienda_piloto_app'@'127.0.0.1';
```

Copia `.env.example` a `.env` si es un clon nuevo. Configura `APP_ENV=local`, `APP_DEBUG=false`, `DB_CONNECTION=mariadb`, `DB_HOST=127.0.0.1`, `DB_DATABASE=tienda_piloto`, `DB_USERNAME=tienda_piloto_app` y `DB_PASSWORD` con la clave de aplicación. La cuenta de migración conserva los permisos de esquema que necesitan las rutinas que crea.

```sh
php artisan key:generate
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

Configura en `.env` un `LECTORES_TOKEN_LOCAL` aleatorio de al menos 32 caracteres y la ruta estable del lector dedicado en `LECTORES_TECLADOS_PERMITIDOS` si se identifica como teclado. La cuenta de caja debe tener acceso a ese dispositivo de entrada. Sigue la guía para instalar las voces y generar sus muestras, y comprueba que esa misma cuenta puede reproducir audio con PipeWire. Luego ejecuta `php artisan tienda:iniciar` y vincula el lector desde **Lectores USB**. [Lectores USB](LECTORES_USB.md) · [Instalación de voces](INTERFAZ_CAJA.md#voz-de-caja)

- Registra el agua por teclado, selecciona la fila y confirma **Pago recibido**. Comprueba la salida de una unidad en Inventario.
- Recibe una compra ficticia del proveedor de prueba y comprueba la entrada de stock. Usa el arroz para probar cantidades fraccionarias.
- Con el lector libre y el navegador cerrado, escanea un código del catálogo y luego un código desconocido. El primero debe aparecer como pendiente de cobro y anunciar su precio. El segundo debe emitir el aviso de error.
- Reserva el lector en **Ventas**, vuelve a **Ventas individuales** por el menú y comprueba que el siguiente código vuelve a registrarse en caja.

El esquema se verificó originalmente con MariaDB 13.1.2. Ejecuta esta secuencia en la versión disponible en la PC con Mint antes de usar el proyecto con datos del negocio. [MariaDB en Ubuntu Noble](https://packages.ubuntu.com/noble/mariadb-server)
