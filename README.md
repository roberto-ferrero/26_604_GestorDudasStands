# Gestor de dudas de stands

Aplicación de Several para registrar consultas del configurador, documentar respuestas y mantener el catálogo de assets. La interfaz y la API comparten MariaDB y los mismos permisos.

[Aplicación publicada](https://robertoferrero.es/visor/several/StandsDudas/) · [Referencia de la API](API.md)

## Uso

Accede con tu código personal. Las consultas reciben el siguiente identificador disponible al guardar. Se puede indicar un código con sufijo para una ampliación, como `DUDA_002b`. Las fichas admiten etiquetas, comentarios, imágenes PNG/JPEG y vínculos a los assets. Cada comentario conserva su autor y fecha. La interfaz muestra la hora de Madrid.

Una resolución parcial o total requiere texto. Una duda resuelta totalmente genera una regla con el mismo sufijo y el texto de resolución. Editar la resolución actualiza la regla. Reabrir la duda o pasarla a parcial retira la regla del listado vigente.

El catálogo de assets conserva precios en euros, base, colocación, compatibilidades y el historial de GLB con autor, fecha y comentario. La baja conserva los vínculos históricos y los archivos. En **Assets → Añadir base** se incorporan nuevas bases. Desde **Dudas → Exportar** se descarga el recopilatorio PDF o el JSON estructurado. El PDF incluye las imágenes y el JSON referencia los archivos por su identificador de API.

## Alojamiento

PHP 8.1 o superior, MariaDB/InnoDB, PDO MySQL, DOM y mbstring. GD reduce el tamaño de las imágenes en el PDF. Instalar Dompdf mediante `composer install --no-dev` en la carpeta privada o descomprimir la distribución oficial 3.1.6 para que exista `dompdf/autoload.inc.php` en esa carpeta.

| Destino SFTP | Contenido |
| --- | --- |
| `/html/visor/several/StandsDudas/` | Solo el contenido de `public/` |
| `/data/stands_dudas_private/` | `src/`, dependencias, `config.local.php` y `var/` |

El respaldo completo incluye las tablas `sd_*` de la base `qasp133` y la carpeta privada. Mantener el código público, el privado y las dependencias en la misma versión. La aplicación inicializa sus tablas en la primera lectura autenticada del catálogo. La conexión necesita permisos de creación e inicialización además de lectura y escritura ordinarias.

## Copia local

Sitúa `config.local.php` en la raíz del repositorio y ejecuta `composer install`. El archivo devuelve un array de PHP con claves `dsn`, `user`, `password` y `users`. El DSN usa `mysql:host=HOST;dbname=BASE;charset=utf8mb4`. En `users`, cada nombre visible tiene el hash de su código generado con `password_hash($codigo, PASSWORD_DEFAULT)`. La clave opcional `storage` permite cambiar el directorio de adjuntos y archivos temporales. La configuración, los adjuntos y las credenciales se mantienen fuera de Git.

Ejecuta `php -S 127.0.0.1:8080 -t public` y abre la dirección local. Para situar el código privado y la configuración en otra carpeta, define `STANDS_HOME` con su ruta absoluta. La interfaz funciona en el subdirectorio del servidor sin reglas de reescritura.
