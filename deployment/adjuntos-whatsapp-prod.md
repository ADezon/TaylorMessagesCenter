# Adjuntos de WhatsApp en producción

Laravel guarda el mensaje entrante y encola `DownloadWhatsappMedia` en `media`. El trabajo consulta los metadatos en Meta, descarga el archivo y lo guarda en `storage/app/private/whatsapp/media/`. El registro de `attachments` vincula el archivo con el mensaje. El chat muestra el estado de la descarga junto al mensaje y ofrece el enlace cuando el archivo está guardado.

## Preparar el despliegue

- Confirma con `php artisan migrate:status` que se han aplicado las migraciones `2026_06_15_165456_create_attachments_table` y `2026_12_11_133155_add_whatsapp_media_id_to_messages_table` como parte del despliegue.
- Usa `QUEUE_CONNECTION=redis` y comprueba que Horizon atiende la cola `media`. Desde el worker debe haber salida HTTPS a `graph.facebook.com`, `lookaside.fbsbx.com` y `lookaside.facebook.com`. La descarga usa el token de WhatsApp configurado en la aplicación.
- Monta el almacenamiento privado persistente antes de arrancar la web y la cola. Si se ejecutan en servidores distintos, ambos necesitan acceso a los mismos archivos en el disco `local`. Incluye los archivos y la base de datos en la misma estrategia de copias y restauración.
- Mantén `public/` como raíz del servidor web. Las descargas pasan por `/attachments/{id}` y requieren sesión. La aplicación autoriza a administradores, supervisores y al operador asignado a la conversación. Mantén `storage/app/private` fuera de enlaces y alias públicos. [Configuración del servidor en Laravel](https://laravel.com/php/docs/13.x/deployment#nginx)

## Permisos del almacenamiento privado

Identifica las cuentas de PHP web y Horizon. El ejemplo usa `www-data`, la cuenta de las [plantillas de Supervisor](supervisor/laravel-horizon.conf). Si las cuentas son distintas, usa un grupo compartido y comprueba que ambos procesos tengan ese grupo activo. Horizon necesita crear directorios y escribir archivos. PHP web necesita atravesar los directorios y leer los archivos.

Desde el directorio de la aplicación y con el almacenamiento persistente ya montado, prepara la carpeta propietaria de los adjuntos.

```bash
worker_user=www-data
web_user=www-data
media_group=www-data
media_root="$(pwd -P)/storage/app/private/whatsapp"

sudo install -d -o "$worker_user" -g "$media_group" -m 2750 "$media_root"
sudo -u "$worker_user" test -w "$media_root" && sudo -u "$worker_user" test -x "$media_root"
sudo -u "$web_user" test -x "$media_root"
```

El modo `2750` del directorio activa `setgid` para que los descendientes hereden el grupo. El disco privado del proyecto crea directorios con `0750` y archivos con `0640`. Si PHP web y Horizon usan cuentas distintas, verifica que la máscara (`umask`) del worker conserve los permisos de grupo de los directorios. Los permisos se deben aplicar también al volumen que se monta en cada despliegue. [Permisos del disco local de Laravel](https://laravel.com/php/docs/13.x/filesystem#local-files-and-visibility)

## Recargar y verificar

Después de activar el código y regenerar la caché de configuración, termina Horizon de forma ordenada para que Supervisor lo vuelva a arrancar con la configuración del release. Usa `taylor-wimpey-horizon` en la comprobación si el servidor usa la plantilla `central-gap.conf`. [Despliegue de Horizon](https://laravel.com/php/docs/13.x/horizon#deploying-horizon)

```bash
php artisan config:cache --no-interaction
sudo -u "$worker_user" php artisan horizon:terminate --no-interaction
sudo supervisorctl status laravel-horizon
sudo -u "$worker_user" php artisan horizon:supervisors --no-interaction
```

1. Confirma que Supervisor muestra `RUNNING` y que `redis:media` aparece en Horizon.
2. Envía un PDF de prueba con un texto que lo acompañe. En el chat debe verse el texto y aparecer el enlace de descarga cuando el archivo esté listo.
3. Descarga el archivo desde la URL pública de producción en una sesión autorizada. En la pestaña **Red** del navegador, comprueba `200 OK`, `Content-Type: application/pdf` y `Content-Disposition: attachment`. Prueba también con un operador que no tenga asignada la conversación y comprueba que recibe `403`.

## Diagnóstico y recuperación

| Síntoma | Qué comprobar |
| --- | --- |
| El chat muestra «Adjunto pendiente de descarga» | Comprueba si hay trabajos pendientes en `media` y si Horizon está procesando esa cola. |
| El chat muestra «No se pudo descargar el adjunto» | Localiza `DownloadWhatsappMedia` en los trabajos fallidos de Horizon. Consulta `media_metadata` y `media_download` en **Logs → Peticiones a Meta**. Si Meta respondió `200`, revisa también los permisos de escritura y el espacio disponible. |
| El enlace devuelve `404` con una sesión autorizada | Comprueba que el registro existe en `attachments`, que el archivo está en la ruta indicada por `disk` y `path`, y que lo puede leer la cuenta de PHP web. Que Horizon lo pueda leer solo confirma el acceso del worker. |

Para diagnosticar un `404`, sustituye la ruta relativa del ejemplo por el valor de `attachments.path` cuando `disk` sea `local`. Si encuentras directorios antiguos con modo `0700`, corrige su grupo y los permisos de paso y lectura en la jerarquía afectada de `whatsapp/media`. Los ajustes de `config/filesystems.php` se aplican al crear archivos y directorios nuevos.

```bash
archivo="$(pwd -P)/storage/app/private/whatsapp/media/AAAA/MM/ID_MENSAJE/ARCHIVO.pdf"
namei -l -- "$archivo"
sudo -u "$web_user" test -r "$archivo"
```

Tras corregir un fallo de descarga, reintenta solo el trabajo `DownloadWhatsappMedia` afectado desde Horizon o con `php artisan queue:retry UUID_DEL_TRABAJO --no-interaction`. Si Meta ya no entrega el archivo y no tienes una copia para restaurar, pide que se reenvíe el adjunto.
