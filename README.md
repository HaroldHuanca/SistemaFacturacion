# Sistema de facturación

[Arranque de producción y acceso desde el panel de Linux Mint](LANZAR_PRODUCCION.md)

Empieza con la guía de tu distribución. Ambas cubren la instalación y actualización, la migración de datos, los lectores, Piper y las pruebas de boletas y facturas.

- [Guía general para Arch Linux](docs/PILOTO_ARCH_LINUX.md)
- [Guía general para Linux Mint](docs/PILOTO_LINUX_MINT.md)

Para iniciar Laravel y el adaptador USB en desarrollo, ejecuta:

```sh
php artisan tienda:iniciar
```

La aplicación queda en [http://127.0.0.1:8000](http://127.0.0.1:8000). Consulta la [guía de lectores USB](docs/LECTORES_USB.md).

Para continuar el desarrollo, revisa el [estado del proyecto](docs/ESTADO_PROYECTO.md) y la [guía de continuidad](docs/HANDOFF.md). La [guía de caja](docs/INTERFAZ_CAJA.md) explica cómo instalar Piper. Cada PC genera sus propios anuncios de precios al registrar ventas individuales. Git conserva el sonido de error compartido en `public/audio/error-caja.wav`.

## Piloto Android y comentarios

La app **Tienda · Caja** comparte las ventas individuales con la web. Permite iniciar sesión como administrador o vendedor, guardar la IP del servidor, buscar productos, escanear con la cámara, cobrar por selección y anular según los permisos del usuario. Consulta la [guía de Android](docs/ANDROID_CAJA.md) para compilarla desde el repositorio y conectarla al servidor del piloto.

Para probar las funciones web, consulta la [guía de caja](docs/INTERFAZ_CAJA.md), [compras](docs/COMPRAS.md), [productos](docs/PRODUCTOS.md) y [clientes y proveedores](docs/CLIENTES_PROVEEDORES.md). El [roadmap](docs/ROADMAP.md) indica qué sigue en desarrollo.

Para reportar un problema en GitHub, incluye el commit o versión de la app, el sistema operativo y, si aplica, el modelo del teléfono. Describe los pasos, el resultado esperado y lo que ocurrió. Usa datos ficticios en capturas y ejemplos.

La [guía de comprobantes locales](docs/COMPROBANTES_LOCALES.md) cubre la generación de boletas y facturas, la descarga del XML y la impresión térmica desde el PDF.

Para recoger los datos del emisor en el local y preparar una segunda PC, usa la [guía de preparación para SUNAT Beta](docs/PREPARAR_EMISOR_SUNAT_BETA.md).
