# Guía general del piloto en Arch Linux

Esta guía cubre una instalación Arch Linux x86_64 desde una sesión de escritorio. Usa una cuenta normal con acceso a `sudo` y una base aislada para las pruebas. Ejecuta los bloques desde Bash.

## 1. Instalar dependencias

```bash
sudo pacman -Syu --needed git curl unzip openssl base-devel php php-sqlite composer nodejs npm mariadb python python-pip acl polkit pipewire-audio wireplumber alsa-utils cups nano
php --ini
php -v
node -v
```

Activa los módulos compartidos que falten. El archivo `90-tienda.ini` se usa en el directorio de lectura adicional mostrado por `php --ini`.

```bash
for modulo in pdo_mysql pdo_sqlite intl zip curl; do
  if ! php -r 'exit(extension_loaded($argv[1]) ? 0 : 1);' "$modulo"; then
    printf 'extension=%s\n' "$modulo" | sudo tee -a /etc/php/conf.d/90-tienda.ini
  fi
done
php -m
``` Si el escritorio no dispone de agente gráfico de Polkit, instala y activa el que corresponda a ese escritorio para poder autorizar lectores.

Para una instancia nueva, inicializa MariaDB una sola vez y arráncala. En una PC que ya usa MariaDB, conserva su directorio y configuración.

```bash
if ! sudo test -d /var/lib/mysql/mysql; then
  sudo mariadb-install-db --user=mysql --basedir=/usr --datadir=/var/lib/mysql
fi
sudo systemctl enable --now mariadb
systemctl is-active mariadb
sudo mariadb -Nse 'SELECT @@socket;'
```

Mantén MariaDB accesible solo localmente en la PC piloto. En la sesión gráfica, comprueba el audio con `wpctl status`. Si el escritorio todavía no activa PipeWire, usa `systemctl --user start pipewire.socket wireplumber.service`. Si necesitas gestionar impresoras en un Arch recién instalado, inicia CUPS con `sudo systemctl enable --now cups` y agrega cada impresora desde la configuración del escritorio. [MariaDB en Arch](https://wiki.archlinux.org/title/MariaDB) · [PHP en Arch](https://wiki.archlinux.org/title/PHP)

## 2. Clonar o actualizar

En una instalación nueva, copia la URL desde **Code** en GitHub y clona el repositorio.

```bash
git clone URL_DEL_REPOSITORIO SistemaFacturacion
cd SistemaFacturacion
```

Para actualizar, detén la tienda con Ctrl+C, haz el respaldo indicado en la sección 8 y entra al clon existente. Comprueba que puedes integrar los cambios locales antes de ejecutar `git pull --ff-only`. Conserva el `.env` y su `APP_KEY`.

Instala las dependencias del commit que vas a probar.

```bash
composer install
composer check-platform-reqs
npm ci
npm run build
```

El lockfile actual requiere PHP **8.4.1 o posterior** y Vite admite Node **22.12+** en la rama 22. Comprueba los módulos PHP `pdo_mysql`, `pdo_sqlite`, `dom`, `mbstring`, `intl`, `openssl`, `zip` y `pcntl`. El lanzador se ejecuta con la cuenta normal del escritorio. [Requisitos de Vite](https://vite.dev/guide/#scaffolding-your-first-vite-project)

## 3. Crear la base y aplicar migraciones

Si la base del piloto ya existe, conserva su nombre, socket y cuentas. Para una instalación nueva, entra a `sudo mariadb` y ejecuta el siguiente bloque tras reemplazar las dos contraseñas por claves distintas.

```sql
CREATE DATABASE tienda_piloto CHARACTER SET utf8mb4 COLLATE utf8mb4_spanish_ci;
CREATE USER 'tienda_piloto_migracion'@'localhost' IDENTIFIED BY 'CAMBIAR_CLAVE_MIGRACION';
CREATE USER 'tienda_piloto_app'@'localhost' IDENTIFIED BY 'CAMBIAR_CLAVE_APLICACION';
GRANT ALL PRIVILEGES ON tienda_piloto.* TO 'tienda_piloto_migracion'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE, SHOW VIEW ON tienda_piloto.* TO 'tienda_piloto_app'@'localhost';
SELECT @@socket;
```

Crea el archivo de configuración si todavía falta.

```bash
test -f .env || cp .env.example .env
chmod 600 .env
nano .env
```

Ajusta `DB_SOCKET` con el valor que devolvió MariaDB. El servidor de caja puede dejarse en localhost durante las pruebas de escritorio.

```dotenv
APP_ENV=local
APP_DEBUG=false
APP_URL=http://127.0.0.1:8000
DB_CONNECTION=mariadb
DB_HOST=localhost
DB_SOCKET=/ruta/al/socket/de/mariadb.sock
DB_DATABASE=tienda_piloto
DB_USERNAME=tienda_piloto_app
DB_PASSWORD="CAMBIAR_CLAVE_APLICACION"
COMPROBANTES_DIRECTORIO=
SUNAT_BETA_BASE=
SUNAT_BETA_AUTOMATICO=false
SUNAT_HORA_ALERTA=22:05
```

Si `COMPROBANTES_DIRECTORIO` está vacío se usa `storage/documentos`. En una instalación con varias bases, asigna una raíz absoluta, privada y distinta por base. Crea la carpeta con permisos para la cuenta de caja y conserva ese árbol al trasladar la base.

```bash
php artisan config:clear
if grep -q '^APP_KEY=$' .env; then php artisan key:generate; fi
php artisan db:show
```

Verifica que `db:show` indica el esquema aislado. Con las cuentas separadas, usa la cuenta de migración solo para aplicar cambios de esquema. Si el piloto ya tiene una cuenta de migración con otro nombre, ajusta el bloque.

```bash
read -rsp 'Contraseña de migración: ' clave_migracion
printf '\n'
DB_USERNAME=tienda_piloto_migracion DB_PASSWORD="$clave_migracion" php artisan migrate
unset clave_migracion
php artisan migrate:status
php artisan test
```

`migrate:status` debe mostrar como ejecutadas **ventas directas** (`2026_12_17_000000`), **comprobantes locales** (`2026_12_18_000000`), **SUNAT Beta** (`2026_12_18_010000`) y **cola Beta** (`2026_12_19_000000`). Las migraciones incrementales preparan la base; el archivo de diseño V3 sirve como referencia. Crea un administrador solo en el esquema nuevo con `php artisan acceso:crear-administrador`. Si restauraste una base, usa sus cuentas existentes.

## 4. Elegir qué datos usar

**Para probar boletas, facturas o SUNAT Beta**, usa una base de datos ficticia creada con el nombre exacto `tienda_piloto`. Este comando habilita la caja web y agrega productos de prueba. Ejecútalo tras crear al administrador.

```bash
php artisan tienda:cargar-datos-piloto --base=tienda_piloto
```

**Para probar los artículos del local**, usa otra base aislada, por ejemplo `tienda_piloto_catalogo`. Repite la creación de base y usuario, las migraciones y la creación del administrador para esa base. Coloca una copia privada de `tiendadb_datos.sql` en `legacy/private/`, ajusta `.env` a ese esquema y ejecuta:

```bash
php artisan config:clear
php artisan tienda:importar-catalogo-piloto --verificar --archivo=legacy/private/tiendadb_datos.sql
php artisan tienda:importar-catalogo-piloto --base=tienda_piloto_catalogo --archivo=legacy/private/tiendadb_datos.sql
```

La importación conserva códigos, precios, proveedores y clientes compatibles. Los productos nuevos parten de stock **100** y mínimo **50**. **NO TRIBUTA** pasa a **POR_REVISAR**. Las ventas históricas, sus correlativos y las cuentas antiguas quedan en el respaldo. Usa el catálogo histórico para pruebas locales y la base ficticia para los envíos a Beta.

**Para continuar un piloto en otra PC con su historial**, restaura el respaldo completo siguiendo la sección 8. Esa opción trae las ventas, pagos y series que ya existían.

## 5. Preparar boletas y facturas

Desde `mariadb --socket=/ruta/al/socket -u tienda_piloto_app -p tienda_piloto`, comprueba `SELECT DATABASE();` y ejecuta este ejemplo en el piloto ficticio. La contraseña se escribe en el diálogo de la terminal. En una copia ya configurada, revisa el emisor y las series existentes antes de registrar otro.

```sql
INSERT INTO tbl_empresa (ruc, razon_social, direccion, ubigeo, distrito, provincia, departamento, activo)
VALUES ('20123456786', 'Emisor ficticio de pruebas', 'Av. Ficticia 123', '080108', 'WANCHAQ', 'CUSCO', 'CUSCO', 1)
ON DUPLICATE KEY UPDATE activo = 1;
SET @empresa = (SELECT id FROM tbl_empresa WHERE ruc = '20123456786');
INSERT INTO tbl_series (id_empresa, tipo, serie, activo)
VALUES (@empresa, 3, 'B001', 1), (@empresa, 1, 'F001', 1)
ON DUPLICATE KEY UPDATE activo = 1;
SELECT id, tipo, serie, contador FROM tbl_series WHERE id_empresa = @empresa;
```

Las series nuevas parten de contador cero y el primer comprobante usa el número 1. `COMPROBANTES_SERIE_CAJA` acepta un código único como `B001` o el ID de la serie. Si varios emisores usan el mismo código, indica el ID. Crea un cliente ficticio con documento de tipo **RUC** desde **Clientes** para probar facturas. Usa **clientehabitual** para las boletas del piloto.

```bash
php artisan config:clear
php artisan tienda:iniciar --sin-lectores --sin-voz
```

En otra terminal, verifica `curl -fsS http://127.0.0.1:8000/api/v1/health`. Abre [Acceso](http://127.0.0.1:8000/acceso) e inicia sesión como administrador.

1. En **Ventas**, registra y cobra una boleta con **B001** y una factura con **F001** y el cliente con RUC. Comprueba en **Historial de ventas** el total cobrado, los folios y que el XML lleva los códigos 03 y 01, respectivamente. Abre los PDF **A4** y **58 mm** y prueba una impresión con el papel configurado en el controlador de cada impresora.
2. En **Ventas individuales**, registra **Agua ficticia 600ml · paquete de 6 unidades**. Comprueba una salida de seis unidades y confirma **Pago recibido**. Debe quedar un solo pago y una boleta. Repite con una presentación inferior a S/ 5.00. Una operación compuesta solo por **POR_REVISAR** conserva el cobro para revisión.
3. En **Compras**, recibe una entrada ficticia y verifica el movimiento de inventario. Para una cantidad decimal puedes usar el arroz del piloto.

El piloto genera el XML local y el PDF al solicitarlo. **SUNAT Beta** es una prueba aparte y usa operaciones ficticias. Para probarla, configura en la base aislada los datos del emisor que usarás en Beta, una serie activa y, si deseas probar firma, instala un certificado de pruebas como `storage/certificates/<RUC>.p12`. Configura `COMPROBANTES_CERTIFICADO_RUC` y `COMPROBANTES_CERTIFICADO_CLAVE` en el archivo privado. Pon el nombre exacto de esa base en `SUNAT_BETA_BASE`, limpia la configuración, reinicia y abre **Historial de ventas → Enviar a SUNAT Beta**. El CDR aceptado tiene código `0`. Para la cola automática de boletas ficticias `PILOTO-*`, activa `SUNAT_BETA_AUTOMATICO=true` y usa `SUNAT_HORA_ALERTA=22:05` para el aviso en la sesión web de administrador. [Pautas de SUNAT Beta](https://orientacion.sunat.gob.pe/12-pautas-servicio-beta)

## 6. Configurar los lectores USB

Detén la tienda si estaba abierta. Prepara Python y el asistente de autorización desde la raíz del repositorio. Si cambiaste la versión de Python y el entorno anterior dejó de funcionar, crea un entorno virtual nuevo antes de instalar las dependencias.

```bash
python3 -m venv .venv
.venv/bin/python -m pip install -r tools/lectores/requirements.txt -r tools/audio/requirements.txt
sudo install -D -o root -g root -m 0755 tools/lectores/autorizar-dispositivo.py /usr/local/libexec/tienda-autorizar-lector
command -v pkexec
.venv/bin/python tools/lectores/capturar.py --listar
```

Si `LECTORES_TOKEN_LOCAL` aún está vacío, genera un valor con `openssl rand -hex 32` y guárdalo en `.env`. Arranca desde la sesión gráfica de la caja con `php artisan tienda:iniciar`.

1. Conecta el lector o receptor inalámbrico. Compara el listado con el dispositivo desconectado para distinguirlo del teclado habitual.
2. En **Lectores USB**, elige el lector y pulsa **Autorizar dispositivo**. Confirma el cuadro de Polkit en el escritorio. Reconecta el dispositivo si el gestor indica que falta permiso.
3. Usa **Probar lector** y escanea un código. Selecciona **Activar lector** y, si corresponde, **Añadir como lector independiente**. Repite con el segundo. Si hay varios usuarios, verifica a qué cuenta se asignan las lecturas.
4. Prueba un código conocido con el lector libre y la pantalla de ventas individuales cerrada. Reabre la caja y verifica una fila pendiente. Prueba un código inexistente y luego reserva el lector en **Ventas**, navega fuera y comprueba que vuelva a caja.

Los dispositivos con número de serie estable pueden conservar el permiso al cambiar de puerto. Los receptores sin serie pueden requerir una autorización nueva. Usa permisos por dispositivo y deja el teclado habitual fuera de la captura.

## 7. Configurar la voz y probar Android

En la misma sesión gráfica usada por la caja, ejecuta `wpctl status` y `pw-play public/audio/error-caja.wav`. Corrige la salida de audio si el WAV no se oye. Para instalar una voz Piper en español:

```bash
mkdir -p .venv/voz/piper
voz_url=https://huggingface.co/rhasspy/piper-voices/resolve/b955d4c0b44d917ff51af8cd5710545f874ccc54/es/es_AR/daniela/high/es_AR-daniela-high
curl -fL "$voz_url.onnx" -o .venv/voz/piper/es_AR-daniela-high.onnx &&
curl -fL "$voz_url.onnx.json" -o .venv/voz/piper/es_AR-daniela-high.onnx.json &&
.venv/bin/python tools/audio/anunciar.py --modelo .venv/voz/piper/es_AR-daniela-high.onnx --muestra .venv/voz/piper/daniela.wav
```

Reinicia con `php artisan tienda:iniciar`. En el encabezado, abre **Voz de caja**, escucha la muestra y aplica la voz. Registra una venta individual para confirmar el anuncio del precio. Los archivos de modelos y caché quedan en la PC. [Ficha y licencia del modelo Daniela](https://huggingface.co/rhasspy/piper-voices/blob/main/es/es_AR/daniela/high/MODEL_CARD)

Para probar desde un teléfono, compila e instala el APK siguiendo la [referencia de Android](ANDROID_CAJA.md). Inicia la tienda con `php artisan tienda:iniciar --host=0.0.0.0` solo en una LAN de pruebas confiable. Activa Avahi según la guía de Android. En el teléfono toca **Buscar servidor**, elige **Caja principal**, inicia sesión y comprueba que escanear un código actualiza la misma caja web.

## 8. Respaldar o trasladar un piloto existente

Pausa la caja y espera a que terminen los envíos activos. Desde la PC de origen, crea un respaldo privado de la base que el piloto usa. El ejemplo usa `tienda_piloto`. Copia también el directorio completo indicado por `COMPROBANTES_DIRECTORIO` y conserva la estructura relativa.

```bash
umask 077
mkdir -p backups
socket_tienda=$(sudo mariadb -Nse 'SELECT @@socket;')
sudo mariadb-dump --socket="$socket_tienda" --single-transaction --routines --triggers --hex-blob tienda_piloto > backups/tienda-piloto.sql
```

En destino, crea una base **vacía** del piloto y las cuentas de la sección 3, antes de aplicar las migraciones. Restaura solo el respaldo generado en el paso anterior, que apunta al esquema que se indique al cliente de MariaDB. Usa una cuenta administradora para restaurar rutinas y vistas. Si la restauración requiere un usuario definidor del origen, recrea la cuenta correspondiente en el destino o pide al administrador que adapte los definidores antes de continuar.

```bash
sudo mariadb tienda_piloto < backups/tienda-piloto.sql
```

Coloca la copia del árbol de comprobantes en una ruta privada, configúrala en `.env` y aplica las migraciones pendientes. Conserva las series y sus contadores. En la PC nueva, vuelve a autorizar los lectores físicos y revisa el dispositivo de audio. Si el respaldo contiene archivos con las rutas antiguas, ejecuta con la caja detenida `php artisan comprobantes:migrar-archivos --base=tienda_piloto`. Abre en el historial un comprobante restaurado y verifica el XML y el PDF. Los respaldos, datos del cliente, certificados y credenciales se transfieren por canales privados.

## Diagnóstico rápido

| Síntoma | Qué revisar |
| --- | --- |
| MariaDB no conecta | `systemctl is-active mariadb`, el socket de `SELECT @@socket` y `php artisan db:show`. |
| No aparece una serie | `php artisan migrate:status`, emisor activo, tipo de serie e ID de `COMPROBANTES_SERIE_CAJA` si hay varias. |
| Un producto se rechaza al facturar | Clasifica POR_REVISAR con el contador. En una factura, comprueba que el cliente tenga tipo de documento RUC. |
| Lector visible sin capturar | Prueba el asistente, reconecta el lector y verifica que el lanzador esté en la sesión gráfica activa. Comprueba las reservas y la cuenta asignada. |
| La muestra funciona, pero la caja queda en silencio | Prueba `pw-play public/audio/error-caja.wav` desde la cuenta del lanzador y verifica que el modelo Piper exista. |
| Aparece un error HTTP | Revisa `storage/logs/laravel.log`. Antes de compartir, omite tokens, credenciales y datos del negocio. |

## Consultar el piloto privado del puerto 8010

Esta instalación local conserva los datos de MariaDB en `storage/app/private/piloto-ficticio/db/`. La instancia privada usa su propio socket y queda detenida al cerrar el lanzador. El esquema se llama `tienda_piloto`, igual que en otra instancia de esta PC. Para distinguirlos hay que indicar el socket correcto.

Desde la raíz del proyecto, si el piloto está detenido, iniciar con `bash storage/app/private/piloto-ficticio/iniciar.sh`. Este lanzador local también inicia los lectores y la voz de caja. En otra terminal, desde la misma carpeta y con la cuenta de escritorio del piloto, abrir una sesión de consulta.

```bash
mariadb --no-defaults --socket="$PWD/storage/app/private/piloto-ficticio/db.sock" \
  --user="$(id -un)" --init-command='SET SESSION TRANSACTION READ ONLY' tienda_piloto
```

Verificar con `SELECT DATABASE(), @@socket;`. Consultar los [detalles de la última boleta](VENTAS_INDIVIDUALES.md#productos-repetidos-en-un-cobro). Salir con `exit`. La opción de solo lectura es una precaución de sesión. Esta cuenta local tiene permisos administrativos en la instancia privada.
