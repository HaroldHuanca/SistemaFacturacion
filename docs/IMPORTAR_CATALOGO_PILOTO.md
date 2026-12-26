# Migrar los datos del piloto

Las guías generales distinguen la carga ficticia, la importación de catálogos desde `tiendadb_datos.sql` y la restauración completa de un piloto existente:

- [Arch Linux](PILOTO_ARCH_LINUX.md#4-elegir-qué-datos-usar)
- [Linux Mint](PILOTO_LINUX_MINT.md#4-elegir-qué-datos-usar)

## Copiar entre dos bases locales del proyecto

Las migraciones de Laravel crean la estructura y los catálogos de referencia. Para incorporar productos de otra instalación actualizada, usa `tienda:copiar-catalogo`. Ejecuta los comandos desde la raíz. En esta PC se necesita `export PHP_INI_SCAN_DIR=":$PWD/.env.php.d"` para cargar PDO MySQL.

### Preparar una base de prueba nueva en el mismo servidor

Elige una base vacía ya creada en MariaDB, por ejemplo `tienda_prueba_2`, con permisos para la cuenta del entorno. Usa un nombre diferente al del origen. Comprueba que Laravel no tenga la configuración en caché. Los prefijos de entorno de estas órdenes solo afectan a su comando.

```bash
DB_DATABASE=tienda_prueba_2 php artisan migrate
DB_DATABASE=tienda_prueba_2 php artisan acceso:crear-administrador
DB_DATABASE=tienda_prueba_2 php artisan ventas:habilitar-caja-web
php artisan tienda:copiar-catalogo --origen=tienda_revision --destino=tienda_prueba_2 --series-prueba
```

Revisa el resumen. Repite el último comando añadiendo `--aplicar` para confirmar. Usa un directorio de comprobantes y una cookie de sesión propios si vas a iniciar otra instancia.

### Actualizar la instancia privada del puerto 8011

Mantén la instancia encendida para que su socket esté disponible. El puerto HTTP y el socket de MariaDB son independientes. Para la vista previa ejecuta

```bash
php artisan tienda:copiar-catalogo --origen=tienda_revision --destino=tienda_piloto_beta \
  --socket-origen=/run/mysqld/mysqld.sock \
  --socket-destino="$PWD/storage/app/private/beta/db.sock" --series-prueba
```

Añade `--aplicar` para importar. Por defecto ambas conexiones utilizan las credenciales y el socket local de Laravel. Al especificar un socket se usa el usuario de Linux autenticado por ese socket. No pases contraseñas por la línea de comandos.

### Alcance

- Respaldar antes de la carga y evitar editar el catálogo durante la operación. El origen se consulta en una transacción de solo lectura. La escritura del destino se confirma en una sola transacción.
- Requiere catálogos de unidades y afectaciones iguales. Se comparan códigos internos y de barras. Ante identificadores contradictorios o ausentes se detiene la copia. Los productos reconocidos se omiten completos, sin sincronizar cambios posteriores de precios o existencias.
- Para los nuevos se incluyen categoría, presentaciones y saldo de Tienda principal. Cada saldo distinto de cero genera un movimiento inicial atribuido al primer administrador activo del destino. No se trasladan ventas, documentos, clientes ni usuarios.
- `--series-prueba` prepara B001, F001 y las series de notas de crédito BC01 y FC01 para el emisor ficticio en esquemas con el segmento piloto, prueba, pruebas o revision. Conserva los contadores existentes. No traslada numeración fiscal ni certificados. Omite esta opción para copiar solo el catálogo.
- En Beta solo usa comprobantes totalmente ficticios. Se comprueba el prefijo PILOTO- de los productos tanto en Historial como en el envío. El operador todavía debe comprobar que emisor, receptor, descripciones e importes sean ficticios. No cambies códigos de productos comerciales para enviarlos.
