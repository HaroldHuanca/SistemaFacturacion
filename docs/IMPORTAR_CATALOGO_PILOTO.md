# Probar con el catálogo histórico

En la PC del piloto, actualiza el proyecto y coloca una copia privada de `tiendadb_datos.sql` en `legacy/tiendadb_datos.sql`. El respaldo completo queda excluido de Git. Si lo guardaste en otro directorio, usa `--archivo=/ruta/al/respaldo.sql`.

Confirma que el `.env` apunta a `tienda_piloto` o a una base aislada con nombre `tienda_piloto_...`. Si quieres ver únicamente artículos del local, prepara un esquema vacío como `tienda_piloto_catalogo` con los pasos de la guía y crea su administrador. Puedes reutilizar la base del piloto anterior y conservar los productos ficticios que ya tiene. [Arch Linux](PILOTO_ARCH_LINUX.md) · [Linux Mint](PILOTO_LINUX_MINT.md)

Desde la raíz del proyecto, con las migraciones aplicadas y un administrador activo:

```bash
php artisan tienda:importar-catalogo-piloto --verificar
php artisan tienda:importar-catalogo-piloto --base=tienda_piloto
php artisan tienda:iniciar
```

Usa en `--base` el nombre exacto de la base configurada. La verificación informa cuántas filas hay en el archivo. La importación informa cuántos registros agregó. Cada producto nuevo recibe su presentación histórica, su código de barras original, categoría, costo y precio. Se conserva la clasificación de afectación y «NO TRIBUTA» se marca para revisión. Los clientes y proveedores mantienen su tipo de documento y estado. Los registros inactivos se pueden consultar desde sus filtros.

El saldo inicial para **cada artículo nuevo** es 100 y el mínimo es 50, con un movimiento de apertura. Estas cantidades pertenecen al piloto. Al repetir la carga se omiten los códigos de barras y documentos que ya existen para conservar los precios editados y el saldo de los artículos probados. Las cuentas, contraseñas y numeración histórica del respaldo quedan fuera de la importación.

En **Productos**, busca por un nombre que conozcas del local. En **Ventas individuales**, registra una unidad con teclado o lector, comprueba la salida en **Inventario** y confirma el efectivo cuando corresponda. La guía mantiene el respaldo de datos fuera del repositorio y el catálogo dentro de la base del piloto.
