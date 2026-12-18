# Dependencias

- PHP CLI con PDO, `pdo_mysql` para MariaDB/MySQL, `pdo_sqlite` para pruebas y extensiones de plataforma verificadas por Composer. En Arch el módulo `pdo_mysql.so` está instalado y puede cargarse por comando con `php -d extension=pdo_mysql`.
- Composer 2 local. En esta fase se verificó la firma SHA-384 del instalador y se instaló el PHAR en `/tmp/tienda-fase0`.
- Node y npm compatibles con Vite. `composer install` y `npm ci` resuelven dependencias locales desde sus lockfiles. El build incluye verificación de tipos con `vue-tsc`.
- MariaDB/MySQL con cuenta de aplicación de privilegios mínimos y cuenta separada para migraciones. El esquema configurado en el entorno actual devuelve 1049. Habilitar la extensión por comando evita cambiar la configuración del sistema.
- Las pruebas HTTP requieren SQLite en memoria. Las del diseño requirieron binarios `mariadbd`, `mariadb-install-db` y `mariadb`. No se instalaron paquetes del sistema.
- El corte de acceso requiere soporte para Argon2id en PHP y escritura del usuario de servicio en los directorios privados de sesiones y caché. No introduce paquetes de Composer ni npm.

- Comprobantes locales. Composer instala Greenter XML, Greenter XMLDSig, Dompdf y la conversión de importes a letras. Se requiere PHP con DOM, mbstring y OpenSSL. El lockfile incluye un polyfill de iconv para equipos con esa extensión deshabilitada.
