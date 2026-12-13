# Despliegue del detector de idioma en producción

Express ejecuta CLD3 en el mismo servidor que Horizon. Laravel le envía el texto del mensaje y los códigos admitidos. Express escucha en `127.0.0.1`. El worker de WhatsApp se conecta por ese puerto. Mantén el puerto fuera del proxy web.

La plantilla [language-detector.conf](supervisor/language-detector.conf) usa el Supervisor que ya gestiona Horizon y Reverb. Supervisor inicia Express al arrancar y vuelve a lanzarlo si termina. [Configuración de Supervisor](https://supervisord.org/configuration.html#program-x-section-settings)

## Primera instalación

1. Desde el directorio de la aplicación, instala las dependencias del release con `npm ci`. Si el despliegue compila los recursos frontend en otro host, `npm ci --omit=dev` basta para ejecutar el servicio en producción. La plantilla usa `/usr/bin/node`. Si Node está instalado en otra ruta, usa la ruta absoluta de un binario accesible por `www-data`. La prueba de arranque se hizo con Node 24.
2. Ajusta `directory`, `command`, `user` y `stdout_logfile` en la plantilla si difieren de los valores del servidor. El directorio de logs debe existir.
3. Instala y comprueba el proceso en Ubuntu o Debian, desde el directorio de la aplicación.

   ```bash
   sudo systemctl enable --now supervisor
   sudo install -m 0644 deployment/supervisor/language-detector.conf /etc/supervisor/conf.d/language-detector.conf
   sudo supervisorctl reread
   sudo supervisorctl update language-detector
   sudo supervisorctl status language-detector
   curl -fsS http://127.0.0.1:3101/health
   ```

   Espera `RUNNING` y `{"status":"ok"}`. Si eliges otro puerto libre, usa el mismo en `LANGUAGE_DETECTOR_PORT`, la URL de Laravel y las comprobaciones.

4. Configura la URL del detector en el `.env` de Laravel.

   ```dotenv
   LANGUAGE_DETECTOR_URL=http://127.0.0.1:3101
   ```

5. Revisa las migraciones pendientes del release con `php artisan migrate:status`. La migración del detector añade dos columnas opcionales a `conversations`. El release debe tener aplicadas también las migraciones de `manual_language` en conversaciones y `language` en contactos. Aplica primero las migraciones de las que depende este cambio si aún están pendientes. El siguiente comando aplica únicamente la del detector. Ejecútalo antes de activar el código nuevo. Después regenera la caché y recarga Horizon para que los workers lean la configuración. [Despliegue de Horizon](https://laravel.com/php/docs/13.x/horizon#deploying-horizon)

   ```bash
   php artisan migrate --force --no-interaction --path=database/migrations/2026_12_12_121507_add_detected_language_to_conversations_table.php
   php artisan config:cache
   php artisan horizon:terminate
   sudo supervisorctl status language-detector laravel-horizon
   ```

## Verificación

Comprueba la detección con un texto de prueba y espera `{"language":"es"}`.

```bash
curl -fsS http://127.0.0.1:3101/detect \
  -H 'Content-Type: application/json' \
  -d '{"text":"Buenos días, me gustaría recibir información sobre las viviendas y concertar una visita para la próxima semana.","languages":["en","es","pt","fr","nl","sv","de"]}'
```

Usa un contacto de prueba para confirmar que el primer WhatsApp recibe una etiqueta en la bandeja y que una selección manual prevalece al llegar otro mensaje. Para verificar el arranque automático, comprueba `systemctl is-enabled supervisor` y vuelve a ejecutar las comprobaciones de estado y salud tras el siguiente reinicio programado.

## Actualización y recuperación

- Tras un despliegue con cambios en JavaScript o dependencias, reinicia Express con `sudo supervisorctl restart language-detector` y repite la prueba de salud. Si cambia la plantilla instalada, usa `reread` y `update language-detector` después de copiarla.
- Consulta el proceso con `sudo supervisorctl tail -100 language-detector`. Laravel registra los fallos de conexión o estado HTTP sin incluir el texto del mensaje. Si Express deja de responder, el worker conserva la recepción y puede usar el idioma del contacto o el prefijo.
- Para desactivar la detección por texto, deja `LANGUAGE_DETECTOR_URL=`, ejecuta `php artisan config:cache` y `php artisan horizon:terminate`. Puedes detener Express con `sudo supervisorctl stop language-detector`. Para revertir el código, conserva las columnas añadidas y los valores guardados. La reversión de la migración elimina ambas columnas y sus datos.
