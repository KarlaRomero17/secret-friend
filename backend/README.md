# Amigo Secreto — Backend (Laravel 12 API)

API REST del organizador de sorteos. PostgreSQL 17, Sanctum (token Bearer) y cola `database`.

## Levantar

```bash
# desde la raíz del repo
docker compose up -d db backend queue
docker compose run --rm backend php artisan migrate
```

API en `http://127.0.0.1:8010/api/v1`. Los secretos van en `.env` (local, ignorado por git); ver `.env.example`. En Docker, `DB_HOST=db` y las credenciales se inyectan desde el `.env` raíz (`POSTGRES_*`).

## Modelo de datos (FASE 2)

Tablas `draws`, `participants`, `draw_exclusions`, `assignments` y `notifications`, con enums `DrawStatus`/`NotificationStatus`, únicos por sorteo, FK compuestas `(participant_id, draw_id)` que impiden referencias entre sorteos distintos y `CHECK` en PostgreSQL (estado válido, sin autoasignación). Factories coherentes para las cinco entidades.

Seeder demo —solo en entorno `local`— con una organizadora, un sorteo `prepared`, 4 participantes y 2 exclusiones (sin asignaciones):

```bash
docker compose run --rm backend php artisan migrate:fresh --seed
```

## Endpoints de dominio (FASE 3)

Todos bajo `auth:sanctum`. Los sorteos ajenos responden **404**. Tras sortear, un sorteo queda congelado (409 `invalid_draw_state`).

| Método | Ruta | Notas |
|---|---|---|
| GET | `/api/v1/dashboard/summary` | Conteos propios (totales, activos, próximos, notificaciones por estado) |
| CRUD | `/api/v1/draws` | Solo borrador/preparado se edita o elimina |
| CRUD | `/api/v1/draws/{draw}/participants` | Teléfono E.164 normalizado (`00`→`+`), único por sorteo |
| GET/POST/DELETE | `/api/v1/draws/{draw}/exclusions` | Participantes del mismo sorteo, sin autoexclusión |
| POST | `/api/v1/draws/{draw}/draw` | Sortea (mín. 3) sin devolver asignaciones; idempotente |
| POST | `/api/v1/draws/{draw}/redraw` | Solo si ninguna notificación fue enviada |
| GET | `/api/v1/draws/{draw}/notifications` | Panel: nombre, teléfono enmascarado, estado, intentos, fechas y error — sin asignaciones |
| POST | `/api/v1/draws/{draw}/notify` | Pone en cola los envíos `pending` (202, jobs únicos con reintentos) |
| POST | `/api/v1/draws/{draw}/notifications/{id}/retry` | Reintenta solo no enviadas (202) |
| GET/POST | `/webhooks/whatsapp` | Verificación y eventos de Meta (firma HMAC-SHA256) |

Entrega de asignaciones por canal (`AssignmentNotifier` + `AssignmentNotifierResolver`, job `SendWhatsAppAssignmentJob`): por defecto **SMS** (`ASSIGNMENT_CHANNEL=sms`, `AndroidSmsService` → pasarela Android propia en `sms-bridge/`, ver `docs/sms-android-gateway.md`) en simulación (`SMS_GATEWAY_MODE=simulation`). WhatsApp/Meta queda como canal alternativo (`ASSIGNMENT_CHANNEL=whatsapp`, `WHATSAPP_MODE=simulation`; ver `docs/whatsapp-setup.md`). En ambos canales el mensaje va al dador y la notificación guarda `channel` + `provider_message_id`.

Errores de dominio: `409 invalid_draw_state`, `422 no_valid_assignment`. No existe endpoint de asignaciones.

## Endpoints de autenticación (FASE 1)

- `POST /api/v1/auth/register` · `POST /api/v1/auth/login` · `POST /api/v1/auth/logout`
- `GET /api/v1/auth/me`
- `POST /api/v1/auth/forgot-password` · `POST /api/v1/auth/reset-password`
- `GET /api/v1/health`

## Pruebas

```bash
docker compose exec backend php artisan test
```

`phpunit.xml` fuerza SQLite en memoria (`force="true"`), así los tests nunca tocan la BD de desarrollo.
