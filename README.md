# Sistema de facturación

Las guías del piloto para [Arch Linux](docs/PILOTO_ARCH_LINUX.md) y [Linux Mint](docs/PILOTO_LINUX_MINT.md) incluyen la instalación desde un clon limpio y la carga del catálogo ficticio en una base aislada.

Si la tienda ya está instalada, sigue la [guía de actualización de la PC del piloto](docs/ACTUALIZAR_PC_PILOTO.md).

Para iniciar Laravel y el adaptador USB en desarrollo, ejecuta:

```sh
php artisan tienda:iniciar
```

La aplicación queda en [http://127.0.0.1:8000](http://127.0.0.1:8000). Consulta la [guía de lectores USB](docs/LECTORES_USB.md).
