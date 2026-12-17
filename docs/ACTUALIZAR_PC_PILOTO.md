# Actualizar la PC del piloto

Para una PC que ya tiene el sistema instalado. Ejecuta los comandos desde la sesión de escritorio de la cuenta que usa la caja. Si vas a instalar desde cero, sigue la guía de tu distribución. [Arch Linux](PILOTO_ARCH_LINUX.md) · [Linux Mint](PILOTO_LINUX_MINT.md)

## 1. Descargar la actualización

Detén la tienda con **Ctrl+C** en la terminal donde se está ejecutando. Abre una terminal Bash y entra a la carpeta del proyecto. Si clonaste en otra ubicación, sustituye `~/SistemaFacturacion`.

```bash
cd ~/SistemaFacturacion
git status --short
git pull --ff-only
git log -1 --oneline
test -f tools/lectores/autorizar-dispositivo.py && echo 'Asistente de lectores disponible'
```

El archivo del asistente debe existir después del pull. Si el pull informa cambios locales incompatibles, detente y revisa esos cambios antes de volver a intentarlo. Conserva el `.env` de la PC, su `APP_KEY` y la configuración de MariaDB.

## 2. Compilar y migrar

Arranca MariaDB como lo haces habitualmente. Si el piloto usa el servicio del sistema, ejecuta `sudo systemctl start mariadb.service`. Si usa una instancia separada, arráncala con su configuración habitual y conserva su puerto o socket en `.env`.

```bash
composer install
npm ci
npm run build
php artisan migrate:status
```

Si el usuario de la aplicación tiene permiso para aplicar migraciones, ejecuta:

```bash
php artisan migrate
```

Si la instalación usa cuentas separadas, ejecuta en su lugar el bloque de abajo. Cambia `tienda_piloto_migracion` si en esa PC elegiste otro nombre. Bash pedirá la contraseña sin mostrarla.

```bash
read -rsp 'Clave de migración: ' clave_migracion
printf '\n'
DB_USERNAME=tienda_piloto_migracion DB_PASSWORD="$clave_migracion" php artisan migrate
unset clave_migracion
php artisan migrate:status
```

La migración `2026_12_17_000000_register_direct_sales` debe quedar como ejecutada. Sirve para que **Ventas** registre ventas reales y movimientos de inventario. Si el piloto ya tiene productos, la carga del catálogo es opcional. Para probar con los productos del local, usa la guía del respaldo privado. [Importación del catálogo](IMPORTAR_CATALOGO_PILOTO.md)

## 3. Instalar el asistente USB una vez

Si todavía falta el entorno virtual, créalo con `python3 -m venv .venv`. Luego ejecuta:

```bash
.venv/bin/python -m pip install -r tools/lectores/requirements.txt
sudo install -D -o root -g root -m 0755 tools/lectores/autorizar-dispositivo.py /usr/local/libexec/tienda-autorizar-lector
.venv/bin/python tools/lectores/capturar.py --listar
```

El comando `sudo install` pide la contraseña de Linux y deja el asistente instalado fuera del clon. Repite la instalación cuando una actualización cambie el archivo del asistente. Para cada lector nuevo, el permiso se pide desde el gestor mediante el diálogo de Polkit del escritorio.

Si `LECTORES_TOKEN_LOCAL` ya está en `.env` y tiene al menos 32 caracteres, úsalo. Si está vacío, genera uno con `openssl rand -hex 32` y colócalo en esa variable. Guarda `.env` sin compartir el token.

```bash
php artisan tienda:iniciar
```

Mantén abierta esta terminal. Desde otra terminal puedes comprobar el servidor:

```bash
curl -fsS http://127.0.0.1:8000/api/v1/health
```

La respuesta esperada es `{"status":"ok"}`. Si usas otro puerto, ajusta también la dirección del navegador.

## 4. Autorizar y probar ambos lectores

1. Conecta el lector por cable y el receptor inalámbrico. Abre [el acceso de caja](http://127.0.0.1:8000/acceso), entra como administrador y abre **Lectores USB**.
2. Para distinguir los candidatos, desconecta solamente uno de los lectores y actualiza la detección. Reconéctalo y selecciona el dispositivo que reaparece. Si ya estaba activo con una configuración anterior, desactívalo primero para pasar a la autorización por dispositivo.
3. Pulsa **Autorizar dispositivo** y confirma el diálogo de Linux en el escritorio de esa PC. A continuación pulsa **Probar lector** y escanea un código. La prueba muestra el código recibido sin registrar una venta.
4. Pulsa **Activar lector**. Elige **Añadir como lector independiente** para usar los dos. Usa **Reemplazar lector** cuando el anterior se haya retirado.
5. Repite el procedimiento con el segundo lector. Desde **Ventas individuales**, escanea un producto del catálogo y comprueba que aparece una sola venta pendiente de cobro. Para comprobar la devolución de la reserva, reserva el lector en **Ventas** y vuelve por el menú a **Ventas individuales** antes de escanear otra vez.

Si el gestor muestra **El asistente local de Linux no está disponible**, comprueba `command -v pkexec` y `test -x /usr/local/libexec/tienda-autorizar-lector`. Ejecuta el lanzador desde la sesión gráfica de caja con un agente de Polkit activo. Si muestra **Falta permiso de Linux**, reconecta el lector y revisa que el adaptador use esa misma sesión. Un receptor sin número de serie puede requerir otra autorización al cambiar de puerto. [Guía de lectores USB](LECTORES_USB.md)
