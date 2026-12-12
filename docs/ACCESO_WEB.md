# Acceso web

La portada enlaza a `/acceso`. Cualquier cuenta activa puede iniciar y cerrar sesión. El administrador puede listar, crear, activar, desactivar y restablecer la contraseña de vendedores. El nombre de usuario admite letras ASCII, números, guion y guion bajo. El correo es opcional. Las contraseñas nuevas requieren confirmación y entre 12 y 128 caracteres y se almacenan con Argon2id.

## Puesta en marcha

1. Resolver el esquema de desarrollo autorizado. La migración crea `tbl_roles` y `tbl_usuarios` en un esquema sin esas tablas. En el entorno habitual las tablas ya existían por la importación V3. Se verificó su estructura y se registró la migración en el lote 1. Evitar revertir ese lote: la reversión intentaría eliminar las tablas de acceso preexistentes.
2. Configurar una `APP_KEY` privada y estable. En un entorno nuevo con `.env` creado a partir de `.env.example`, ejecutar `php artisan key:generate`. Para un archivo existente sin esa variable, el operador autorizado puede añadir `APP_KEY=` antes de generar la clave. Configurar `APP_DEBUG=false`.
3. Con la cuenta de migraciones y la conexión apuntando al esquema autorizado, ejecutar `php -d extension=pdo_mysql artisan migrate`. Omitir la opción `-d` si la extensión ya está habilitada.
4. Con la cuenta de ejecución, ejecutar `php -d extension=pdo_mysql artisan acceso:crear-administrador`. El comando pide la contraseña sin eco y se niega a crear otro administrador si ya existe uno.
5. Compilar con `npm run build` y arrancar el servidor local según [HANDOFF.md](HANDOFF.md). Usar HTTPS y `SESSION_SECURE_COOKIE=true` al habilitar el acceso desde otras terminales de la LAN.

| Variable | Valor inicial |
| --- | --- |
| `SESSION_DRIVER` | `file` |
| `SESSION_LIFETIME` | 30 minutos de inactividad |
| `ACCESS_MAX_ATTEMPTS` | 5 fallos por cuenta |
| `ACCESS_LOCK_MINUTES` | 15 minutos |

La API limita también el inicio de sesión a 30 solicitudes por minuto por IP. Cambiar la contraseña invalida las sesiones anteriores; una cuenta desactivada pierde acceso en su siguiente solicitud protegida.

## API web

| Ruta | Uso |
| --- | --- |
| `POST /api/v1/sesion` | Autenticar con `nombre_usuario` y `password`. Devuelve el usuario y un token CSRF actualizado. |
| `GET /api/v1/sesion` | Consultar la cuenta autenticada. |
| `DELETE /api/v1/sesion` | Cerrar sesión y rotar el token CSRF. |
| `GET /api/v1/vendedores` | Listar vendedores como administrador. |
| `POST /api/v1/vendedores` | Crear un vendedor con confirmación de contraseña. |
| `PATCH /api/v1/vendedores/{id}` | Cambiar el estado `activo` de un vendedor. |
| `PUT /api/v1/vendedores/{id}/contrasena` | Restablecer su contraseña y limpiar el bloqueo. |

Las operaciones de escritura usan la cookie de sesión y `X-CSRF-TOKEN`. La interfaz obtiene el token inicial de `/acceso`.
