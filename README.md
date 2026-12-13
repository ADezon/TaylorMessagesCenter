# Taylor Wimpey Call Center — Plataforma de Atención WhatsApp

Plataforma monolítica Laravel para atención comercial vía WhatsApp Business Cloud API. Permite que operadores humanos gestionen conversaciones entrantes de WhatsApp en tiempo real.

## Requisitos del sistema

- PHP 8.6 para desarrollo y producción
- MySQL 8.0+
- Redis 7+
- Node.js 22+ y npm
- Composer 2

## Instalación

```bash
# 1. Clonar el repositorio
git clone <repo-url> && cd Website

# 2. Instalar dependencias PHP
composer install

# 3. Instalar dependencias frontend
npm install

# 4. Configurar entorno
cp .env.local .env
php artisan key:generate

# 5. Editar .env con los datos de conexión reales:
#    - DB_DATABASE, DB_USERNAME, DB_PASSWORD
#    - REDIS_HOST, REDIS_PORT, REDIS_PASSWORD
#    - WHATSAPP_ACCESS_TOKEN, WHATSAPP_PHONE_NUMBER_ID, WHATSAPP_VERIFY_TOKEN
#    - REVERB_APP_ID, REVERB_APP_KEY, REVERB_APP_SECRET

# 6. Ejecutar migraciones y seeders
php artisan migrate --seed

# 7. Compilar assets frontend
npm run build

# 8. Iniciar el servidor
php artisan serve
# En paralelo, arrancar Horizon y Reverb:
php artisan horizon &
php artisan reverb:start &
```

## Stack tecnológico

| Componente | Tecnología | Versión |
|---|---|---|
| Backend | Laravel | 13.x |
| Lenguaje | PHP | 8.6 |
| Base de datos | MySQL | 8.0 |
| Caché / Colas | Redis | 7+ |
| WebSockets | Laravel Reverb | 1.x |
| Colas asíncronas | Laravel Horizon | 5.x |
| Frontend | Livewire + Alpine.js + Tailwind CSS | 4.x / 4.x |
| Auth | Laravel Fortify + Passkeys | 1.x |
| Pruebas | Pest / PHPUnit | 5.x / 13.x |

## Variables de entorno

```env
# Aplicación
APP_NAME="Taylor Wimpey Call Center"
APP_URL=https://example.com
APP_ENV=production
APP_DEBUG=false

# Base de datos
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=TAYLOR_WHATSAPP
DB_USERNAME=admin
DB_PASSWORD=

# Redis (colas, caché, sesiones, broadcasting)
QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=redis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379

# Reverb (WebSockets)
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=<generado>
REVERB_APP_KEY=<generado>
REVERB_APP_SECRET=<generado>
REVERB_HOST=localhost
REVERB_PORT=8080
REVERB_SCHEME=http

VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"

# WhatsApp Business Cloud API
WHATSAPP_ACCESS_TOKEN=<token-de-meta>
WHATSAPP_PHONE_NUMBER_ID=<id-del-numero>
WHATSAPP_VERIFY_TOKEN=<token-de-verificacion-webhook>
WHATSAPP_APP_SECRET=<app-secret-de-meta>
WHATSAPP_GRAPH_API_VERSION=v22.0
```

## Procesos en producción

Instala las dependencias del lock en el servidor con PHP 8.6 y comprueba la versión y las extensiones de PHP disponibles en ese entorno.

```bash
composer install --no-dev --optimize-autoloader --no-interaction
composer check-platform-reqs --no-dev
```

Supervisor gestiona Horizon y Reverb. Horizon inicia los workers de cola.

```ini
# /etc/supervisor/conf.d/laravel-horizon.conf
[program:laravel-horizon]
command=php /ruta/al/proyecto/artisan horizon
autostart=true
autorestart=true
user=www-data

# /etc/supervisor/conf.d/laravel-reverb.conf
[program:laravel-reverb]
command=php /ruta/al/proyecto/artisan reverb:start
autostart=true
autorestart=true
user=www-data
```

Cron del sistema para el scheduler:

```cron
* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1
```

Las plantillas de Supervisor y cron están en `deployment/`. El detector de idioma también usa Supervisor. Consulta la [guía de despliegue del detector en producción](deployment/detector-idioma-prod.md). Para los archivos recibidos, consulta la [guía de adjuntos de WhatsApp en producción](deployment/adjuntos-whatsapp-prod.md).

## Endpoints expuestos

### Públicos (sin autenticación)

| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/webhooks/whatsapp` | Verificación del webhook de Meta (`hub.mode`, `hub.verify_token`, `hub.challenge`) |
| `POST` | `/webhooks/whatsapp` | Recepción de payloads de Meta (mensajes entrantes y estados de entrega) |

### Panel privado (requiere autenticación)

| Método | Ruta | Middleware | Descripción |
|---|---|---|---|
| `GET` | `/` | — | Redirige a dashboard si autenticado, a login si no |
| `GET` | `/dashboard` | `auth` | Dashboard del operador con métricas en tiempo real |
| `GET` | `/conversations` | `auth` | Bandeja de conversaciones (pendientes, mis chats, fuera de horario) |
| `GET` | `/conversations/{id}` | `auth` | Chat de una conversación con historial de mensajes |
| `GET` | `/attachments/{id}` | `auth` + Policy | Descarga protegida de adjuntos |
| `GET` | `/settings` | `auth` + `role:admin,supervisor` | Configuración de horarios y auto-respuestas |
| `GET` | `/{team}/dashboard` | `auth` `verified` `team` | Dashboard de equipo (legacy) |

### Rutas de Fortify (gestionadas automáticamente)

| Método | Ruta | Descripción |
|---|---|---|
| `GET/POST` | `/login` | Inicio de sesión |
| `POST` | `/logout` | Cierre de sesión |
| `GET/POST` | `/register` | Registro de nuevo operador |
| `GET/POST` | `/forgot-password` | Recuperación de contraseña |
| `GET/POST` | `/reset-password` | Restablecer contraseña |
| `GET/POST` | `/user/two-factor-authentication` | Gestión 2FA |
| `GET/POST` | `/user/two-factor-qr-code` | Código QR para 2FA |
| `GET/POST` | `/user/two-factor-recovery-codes` | Códigos de recuperación 2FA |
| `GET/POST` | `/user/confirm-password` | Confirmación de contraseña |
| `GET/POST` | `/passkeys/login` | Login con passkey |
| `GET/POST` | `/user/passkeys` | Gestión de passkeys |

## Roles y permisos

| Rol | Acceso |
|---|---|
| **Admin** | Acceso total. Dashboard, todas las conversaciones, settings, Horizon. |
| **Supervisor** | Dashboard, todas las conversaciones, settings. Sin acceso a Horizon. |
| **Operator** | Dashboard, bandeja de conversaciones pendientes, sus chats asignados. Sin acceso a settings ni Horizon. |

Los usuarios se crean con rol `operator` por defecto. Para asignar roles manualmente:

```bash
php artisan tinker --execute 'App\Models\User::where("email", "admin@example.com")->update(["role" => "admin"]);'
```

El seeder crea tres usuarios de prueba:
- `admin@example.com` (admin)
- `supervisor@example.com` (supervisor)
- `operator@example.com` (operator)

Contraseña para todos: `password`

## Flujo de trabajo completo

### 1. Registro y login

1. El operador accede a `/register` y crea su cuenta (rol `operator` por defecto)
2. Al iniciar sesión, su estado cambia a `available` y se emite `OperatorStatusChanged`
3. Es redirigido al dashboard (`/dashboard`)

### 2. Recepción de mensaje WhatsApp

```
Cliente envía WhatsApp
        ↓
Meta → POST /webhooks/whatsapp
        ↓
Controlador guarda payload en whatsapp_webhook_events
        ↓
Job ProcessWhatsappWebhookEvent (cola whatsapp-webhooks)
        ↓
Parser extrae mensajes del payload JSON
        ↓
Crea/actualiza Contact (por phone_number)
        ↓
Crea/recupera Conversation (pending si horario, out_of_hours si no)
        ↓
Crea Message (idempotente por whatsapp_message_id)
        ↓
Evento NewIncomingConversation → canal private.conversations
        ↓
Auto-respuesta fuera de horario (si aplica)
Timeout de no-asignación programado (si dentro de horario)
```

### 3. Toma de conversación

1. Operador ve la conversación en la pestaña "Pendientes" de la bandeja
2. Pulsa **Tomar** → `ConversationAssignmentService::take()`
3. Asignación atómica con `SELECT ... FOR UPDATE` (previene doble asignación)
4. Conversación pasa a `assigned`, se crea registro en `conversation_assignments`
5. Evento `ConversationTaken` → canales `private.conversations` + `private.conversation.{id}`

### 4. Chat en tiempo real

1. Operador accede a `/conversations/{id}`
2. Se cargan los últimos 100 mensajes con scroll al final
3. `MessageComposer` permite escribir y enviar (Enter para enviar)
4. El mensaje se guarda como `queued` y se dispara `SendWhatsappMessage`
5. Al recibir respuesta de Meta: `sent` → `delivered` → `read`
6. Los cambios de estado se emiten vía `MessageSent` / `MessageDelivered` / `MessageRead` / `MessageFailed`

### 5. Cierre de conversación

1. Operador pulsa **Cerrar** en el chat
2. `ConversationAssignmentService::close()` → estado `closed`
3. `closed_at` y `closed_by` registrados
4. Evento `ConversationClosed`
5. Si el cliente vuelve a escribir, se crea una **nueva** conversación

## Colas de Horizon

| Cola | Prioridad | Responsabilidad |
|---|---|---|
| `whatsapp-webhooks` | Máxima | Recepción y procesamiento de payloads entrantes |
| `whatsapp-outbound` | Alta | Envío de mensajes a Meta Graph API |
| `default` | Media | Timeouts de no-asignación, tareas generales |
| `media` | Baja | Descarga de archivos adjuntos (imágenes, audio, vídeo) |
| `maintenance` | Mínima | Cierre de conversaciones inactivas, limpieza de logs |

## Canales WebSocket (Reverb)

| Canal | Tipo | Acceso |
|---|---|---|
| `private-conversations` | Privado | Todos los usuarios autenticados |
| `private-conversation.{id}` | Privado | Operador asignado, admin, supervisor |
| `presence-operators` | Presencia | Todos los usuarios autenticados |

## Eventos broadcast

| Evento | Canal | Disparador |
|---|---|---|
| `NewIncomingConversation` | `private-conversations` | Nueva conversación creada desde webhook |
| `NewIncomingMessage` | `private-conversations` + `private-conversation.{id}` | Nuevo mensaje entrante |
| `ConversationTaken` | `private-conversations` + `private-conversation.{id}` | Operador toma conversación |
| `ConversationClosed` | `private-conversations` + `private-conversation.{id}` | Conversación cerrada |
| `MessageSent` | `private-conversation.{id}` | Mensaje enviado a WhatsApp |
| `MessageDelivered` | `private-conversation.{id}` | WhatsApp confirma entrega |
| `MessageRead` | `private-conversation.{id}` | WhatsApp confirma lectura |
| `MessageFailed` | `private-conversation.{id}` | Error al enviar a WhatsApp |
| `OperatorStatusChanged` | `presence-operators` | Cambio de estado de operador |

## Base de datos

### Tablas del dominio WhatsApp

| Tabla | Descripción |
|---|---|
| `contacts` | Usuarios finales de WhatsApp (phone_number único) |
| `conversations` | Conversaciones operativas con estados y tiempos |
| `messages` | Mensajes individuales (inbound/outbound) con idempotencia |
| `attachments` | Archivos multimedia asociados a mensajes |
| `whatsapp_webhook_events` | Payloads brutos de Meta (auditoría y debug) |
| `conversation_assignments` | Histórico de asignaciones operador-conversación |

### Tablas de configuración

| Tabla | Descripción |
|---|---|
| `business_hours` | Horario comercial por día de la semana (L-V) |
| `auto_reply_rules` | Reglas de auto-respuesta (`out_of_hours`, `operators_busy`) |
| `settings` | Configuración general (timeouts, timezone, etc.) |

### Tablas de operadores

| Tabla | Descripción |
|---|---|
| `users` | Usuarios autenticados con columna `role` (admin, supervisor, operator) |
| `operator_statuses` | Estado actual del operador (online, available, busy, away, offline) |

### Tablas del sistema

| Tabla | Descripción |
|---|---|
| `teams` / `team_members` / `team_invitations` | Sistema de equipos |
| `passkeys` | Autenticación WebAuthn sin contraseña |
| `jobs` / `failed_jobs` / `job_batches` | Colas de trabajo |
| `cache` / `cache_locks` / `sessions` | Infraestructura Laravel |

## Estados de conversación

```
pending       → Nueva, sin operador
assigned      → Asignada a operador, sin interacción aún
active        → Conversación en curso
waiting_user  → Esperando respuesta del cliente
waiting_agent → Esperando respuesta del operador
out_of_hours  → Recibida fuera del horario comercial
closed        → Finalizada
```

Transiciones principales: `pending → assigned → active ⇄ waiting_user ⇄ waiting_agent → closed`

## Estados de mensaje

```
received  → Recibido del cliente (inbound)
queued    → Encolado para envío (outbound)
sending   → Enviando a Meta
sent      → Aceptado por Meta (✓)
delivered → Entregado al dispositivo (✓✓)
read      → Leído por el cliente (✓✓ azul)
failed    → Error de envío (⚠)
```

## Auto-respuestas

### Fuera de horario
Si un cliente escribe cuando la oficina está cerrada, se envía inmediatamente un mensaje automático con el texto configurado en `auto_reply_rules` (key `out_of_hours`).

### Operadores ocupados
Si una conversación dentro de horario no es tomada por ningún operador en el tiempo configurado (por defecto 300s), se envía el mensaje de `operators_busy`.

La idempotencia se garantiza mediante las columnas `out_of_hours_auto_reply_sent_at` y `busy_auto_reply_sent_at` en `conversations`.

## Tareas programadas (Scheduler)

| Tarea | Frecuencia | Descripción |
|---|---|---|
| Cierre de conversaciones inactivas | Cada hora | Cierra conversaciones sin actividad en 24h |
| Limpieza de webhook events | Semanal | Elimina payloads procesados de hace >30 días |
| Limpieza de invitaciones expiradas | Diaria | Elimina team invitations caducadas |

## Pruebas

Ejecuta la suite con PHP 8.6 y las extensiones PDO para MySQL y SQLite. En Ubuntu con PHP 8.6 instalado desde el PPA de Ondřej Surý, el paquete `php8.6-sqlite3` habilita el controlador SQLite. Las pruebas de integración usan la base de datos MySQL `TAYLOR_WHATSAPP_TESTING` definida en `phpunit.xml`. Mantén esa base separada de los datos de la aplicación porque la suite ejecuta migraciones sobre ella.

```bash
# Ejecutar todos los tests
php artisan test --compact

# Ejecutar un test específico
php artisan test --filter=MvpAcceptanceTest

# Formatear código
vendor/bin/pint --dirty --format agent
```

## Estructura del proyecto

```
app/
  Enums/              # ConversationStatus, MessageDirection, UserRole, etc.
  Events/             # Eventos broadcast (10 eventos)
  Exceptions/         # ConversationAlreadyAssignedException
  Http/
    Controllers/      # WhatsAppWebhook, AttachmentController
    Middleware/        # EnsureUserHasRole
    Responses/         # LoginResponse (con actualización de presencia)
  Jobs/               # 7 jobs asíncronos para colas
  Livewire/           # Componentes: Dashboard, Conversations, Settings
  Models/             # 12 modelos Eloquent
  Policies/           # ConversationPolicy, AttachmentPolicy
  Providers/          # FortifyServiceProvider, HorizonServiceProvider
  Services/           # Capa de dominio: WhatsApp, Conversations, Messages,
                      #   BusinessHours, AutoReplies, Attachments
config/
  fortify.php         # Configuración de autenticación
  horizon.php         # 5 colas con prioridades y waits configurados
  reverb.php          # Servidor WebSocket
  services.php        # Credenciales WhatsApp
database/
  migrations/         # 18 migraciones
  factories/          # User, Contact, Conversation, Message, Attachment
  seeders/            # User, BusinessHours, AutoReplyRules, Settings
deployment/
  supervisor/         # Plantillas para laravel-horizon y laravel-reverb
  cron/               # Línea de crontab del scheduler
routes/
  web.php             # Rutas de la aplicación
  channels.php        # Canales de broadcasting (3 canales)
  console.php         # Tareas programadas del scheduler
tests/                # 204 tests en 20 archivos
tasks/                # Especificaciones SDD (SPEC-001 a SPEC-024)
```
