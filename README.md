# ZanevSpace

Aplicación web en ES y EN para registrar suscripciones y prever sus renovaciones. Usa Laravel 13, PHP 8.4 y MariaDB 11.8. Las suscripciones y los pagos se anotan manualmente.

## Desarrollo

- Instala el código y los recursos con los lockfiles. Ejecuta `composer install`, `composer check-platform-reqs`, `npm ci` y `npm run build`.
- Prepara un archivo de entorno privado. Para Docker Compose, configura las variables requeridas por `compose.yaml` y mantén ese archivo fuera del repositorio. La aplicación, Adminer y Mailpit usan en el entorno habitual los puertos 8095, 8096 y 8097 de loopback.
- En una base nueva de desarrollo, ejecuta `php artisan migrate`, `php artisan zanev:sysop-create` y `php artisan zanev:catalog-import`. El comando de SysOp solicita la contraseña en la terminal.
- Ejecuta `php artisan test --do-not-cache-result` en una base desechable. Las pruebas del lote histórico de marcas requieren sus fixtures privadas autorizadas. El catálogo textual se instala sin esas fixtures.

## Distribución

La disposición de desarrollo usa `public/` en la raíz Laravel. La instalación separada admite `/home/www/public` y `/home/www/private/zanevspace`. Construye en Linux con PHP 8.4, Composer sin dependencias dev y recursos generados desde el lockfile de npm. Usa configuración, almacenamiento y credenciales propios de cada destino.

La publicación de imágenes depende de los derechos de cada versión y destino. El catálogo registra procedencia y créditos. Las marcas reservadas se representan mediante el nombre y un icono de sustitución. Los avisos de fuentes e iconos se distribuyen con los recursos correspondientes.
