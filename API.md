# API del gestor de dudas

Todas las operaciones usan HTTPS. El punto de entrada es `https://robertoferrero.es/visor/several/StandsDudas/api.php?r=RUTA`. Identifícate con la cabecera `X-Access-Code`. El servidor acepta también `Authorization: Bearer <código>` cuando el alojamiento transmite esa cabecera a PHP. Los accesos de Roberto y Several tienen las mismas operaciones. El servidor obtiene el autor del código y asigna la fecha UTC.

## Cliente para chats

Desde esta copia del repositorio, usa el cliente con Python 3.10 o posterior. Lee el código de la variable de proceso `STANDS_CODE` o lo pide de forma oculta. Cada ejemplo usa el identificador numérico devuelto en el catálogo, que puede diferir del número de la duda.

```text
python tools/stands.py GET catalog
python tools/stands.py POST doubts --json nueva.json
python tools/stands.py PATCH doubts/7 --json resolucion.json
python tools/stands.py POST doubts/7/comments --json comentario.json
python tools/stands.py POST doubts/7/images --file captura.png
python tools/stands.py POST assets/2/versions --file balda.glb --note "Ajuste del soporte"
python tools/stands.py GET export/pdf --output recopilatorio.pdf
python tools/stands.py GET export/json --output recopilatorio.json
```

Para enviar un objeto por la entrada estándar usa `--json -`. Las cargas de archivos usan `multipart/form-data`, campo `file` y campo opcional `note`. Los adjuntos y exportaciones requieren la misma autenticación que el catálogo.

## Operaciones

| Método | Ruta | Entrada y resultado |
| --- | --- | --- |
| GET | `session` | Identidad autenticada. |
| GET | `catalog` | Dudas, comentarios, imágenes, assets, versiones, bases, reglas y `next_code`. |
| GET | `doubts/{id}` | Ficha completa. |
| POST | `doubts` | Requiere `title` y `description`. Opcionales `code`, `tags` (lista de textos), `status`, `resolution` y `asset_ids` (lista de enteros). Omitir `code` reserva el siguiente al guardar. |
| PATCH | `doubts/{id}` | `revision` actual y campos que se modifican. `asset_ids` y `tags` reemplazan sus listas completas cuando se incluyen. |
| POST | `doubts/{id}/comments` | JSON con `body`. Añade un comentario permanente. |
| POST | `doubts/{id}/images` | Una imagen por petición, PNG/JPEG, hasta 12 MiB y 18 megapíxeles. |
| POST | `bases` | JSON con `name`. |
| POST | `assets` | `name`, `base_id`, y opcionalmente `price` (dos decimales en euros), `placement`, `compatibility`. |
| GET | `assets/{id}` | Metadatos y todas las versiones del GLB. |
| PATCH | `assets/{id}` | `revision` actual y cambios. `active: false` da de baja y `active: true` reactiva. |
| POST | `assets/{id}/versions` | Un GLB 2.0 y un comentario opcional. Se asigna el siguiente número de versión. Límite de aplicación de 128 MiB, sujeto al límite PHP del alojamiento. |
| GET | `files/{id}` | Contenido binario autenticado. |
| GET | `rules` | Reglas vigentes, con identificador de duda y assets vinculados. |
| GET | `export/json` | Catálogo descargable con referencias autenticadas a los binarios. |
| GET | `export/pdf` | PDF descargable con todas las dudas, capturas, comentarios, resoluciones, reglas y detalles de assets asociados. |

Los códigos de estado son `open` (Sin resolver), `partial` (Resuelta parcialmente) y `resolved` (Resuelta totalmente). Para resolver una duda envía, por ejemplo, `{"revision":1,"status":"resolved","resolution":"Texto de la confirmación técnica."}`. Los campos omitidos conservan su valor.

La interfaz web usa `POST session` con JSON `{"code":"…"}` y recibe una cookie y un valor `csrf`. Envía ese valor en `X-CSRF-Token` en las mutaciones con cookie, incluido `DELETE session` para salir. La autenticación por cabecera evita la necesidad de gestionar cookies.

Los errores devuelven un objeto JSON con `error`. HTTP 401 indica que falta autorización, 403 que la sesión requiere un token CSRF correcto, 409 indica conflicto de revisión o nombre, 422 identifica datos inválidos y 429 limita intentos de acceso fallidos. Tras un conflicto, vuelve a leer la ficha antes de guardar. Para reintentar una carga interrumpida comprueba primero las imágenes o versiones ya recibidas.
