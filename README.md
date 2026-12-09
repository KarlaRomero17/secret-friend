# Amigo Secreto

Aplicación móvil para organizar intercambios de regalos: el organizador crea sorteos, registra participantes y restricciones, ejecuta el sorteo y el sistema notifica a cada persona, en privado por **SMS normal** (a través de un teléfono Android propio como pasarela, sin coste por mensaje de API), quién es su amigo secreto. Las asignaciones nunca se exponen al organizador.

## Estado del proyecto

- **FASE 0 — Análisis:** aprobada.
- **FASE 1 — Inicialización:** completada (proyectos, PostgreSQL, comunicación API y autenticación básica).
- **FASE 2 — Base de datos:** completada (migraciones, modelos, relaciones, factories y seeder demo).
- **FASE 3 — Backend:** completada (CRUD de sorteos/participantes/exclusiones, algoritmo de sorteo, dashboard y endpoints REST).
- **FASE 4 — App Flutter:** completada (tema, navegación inferior, auth, dashboard, sorteos, participantes, exclusiones y sorteo).
- **FASE 5 — WhatsApp:** completada (servicio Cloud API en simulación por defecto, jobs con reintentos, webhooks de estado, panel de notificaciones).
- **FASE 6 — Integración:** completada (deep link de restablecimiento, pruebas completas backend/Flutter, verificación en emulador).
- **FASE 7 — Finalización:** completada (Docker de producción, firma/release Android, preparación iOS y documentación). Pendientes fuera del repo: dominio/servidor, keystore y credenciales de Meta.
- **Canal SMS (post FASE 7):** completado en código — interfaz `AssignmentNotifier`, `AndroidSmsService` en simulación por defecto, pasarela `sms-bridge/` verificada en emulador y corrección del destinatario (el mensaje va al dador). Pendiente de prueba con el teléfono real: instalar la pasarela, pasar `SMS_GATEWAY_MODE=live` y enviar el primer SMS de prueba al número propio.

## Stack y versiones fijadas

| Componente | Versión |
|---|---|
| Flutter / Dart | 3.50.2 / 3.14.2 (stable) |
| Laravel | 12.76.0 |
| PHP | 8.3 (contenedor) |
| Laravel Sanctum | 4.5.0 |
| PostgreSQL | 17-alpine (contenedor, puerto local 5434) |
| Android SDK | API 36, build-tools 36.0.0, JDK Temurin 17.0.21.1 |

Dependencias Flutter: Riverpod 3.5, GoRouter 18.2, Dio 5.11, flutter_secure_storage 11.2.

## Estructura

```
backend/    Laravel 12 — API REST /api/v1, PostgreSQL, Sanctum, colas
mobile/     Flutter (Android) — Riverpod + GoRouter + Dio
sms-bridge/ Android — pasarela SMS en red local (sin dependencias)
docker-compose.yml  db + backend + queue
```

## Puesta en marcha local

Requisitos en esta máquina (instalados a nivel de usuario, sin `sudo`): Flutter en `~/development/flutter`, JDK 17 en `~/.jdks/jdk-17`, Android SDK en `~/Android/Sdk` y Docker. Las variables `JAVA_HOME`, `ANDROID_HOME` y el `PATH` ya están en `~/.bashrc`.

```bash
# 1) Backend + PostgreSQL + worker de colas
docker compose up -d db backend queue
docker compose run --rm backend php artisan migrate

# API: http://127.0.0.1:8010/api/v1   (salud: /api/v1/health)

# 2) App en emulador (el emulador llega al host vía 10.0.2.2)
flutter emulators --launch amigo_pixel
cd mobile && flutter run

# Dispositivo físico por USB (el puerto solo escucha en localhost):
adb reverse tcp:8010 tcp:8010
flutter run --dart-define=API_BASE_URL=http://127.0.0.1:8010/api/v1
```

Los archivos `.env` (raíz y `backend/`) son locales y están excluidos por `.gitignore`; contienen la contraseña de PostgreSQL generada en esta máquina. Para una instalación nueva hay que crearlos a partir de `backend/.env.example` y definir `POSTGRES_DB`, `POSTGRES_USER` y `POSTGRES_PASSWORD` en el `.env` raíz.

## Autenticación (API)

| Método | Ruta | Notas |
|---|---|---|
| POST | `/api/v1/auth/register` | Devuelve usuario + token Bearer |
| POST | `/api/v1/auth/login` | `device_name` opcional |
| POST | `/api/v1/auth/logout` | Revoca el token actual |
| GET | `/api/v1/auth/me` | Usuario autenticado |
| POST | `/api/v1/auth/forgot-password` | Respuesta genérica anti-enumeración |
| POST | `/api/v1/auth/reset-password` | Token del correo; revoca todas las sesiones |

## Pruebas

```bash
docker compose exec backend php artisan test   # backend (SQLite en memoria)
cd mobile && flutter analyze && flutter test   # Flutter
```

## Documentación

- `docs/sms-android-gateway.md` — pasarela SMS Android propia: instalación, contrato HTTP, variables y prueba guiada.
- `docs/whatsapp-setup.md` — requisitos y activación de WhatsApp/Meta (canal alternativo).
- `docs/deployment.md` — despliegue de producción del backend (Docker/Nginx, HTTPS, backups).
- `docs/mobile-release.md` — firma y build release de Android, preparación iOS y checklist.

## Notas

- El canal por defecto es **SMS** (`ASSIGNMENT_CHANNEL=sms`, `SMS_GATEWAY_MODE=simulation`): no se envía ningún SMS real hasta activar `live` con la pasarela instalada. Ver `docs/sms-android-gateway.md`.
- WhatsApp (Cloud API) sigue implementado como canal alternativo, también en simulación y sin credenciales de Meta. Ver `docs/whatsapp-setup.md`.
- Corrección de destinatario: el mensaje de asignación siempre va al teléfono del **dador** (quien debe descubrir a su amigo secreto). Una versión anterior de WhatsApp lo enviaba al receptor; corregido en `WhatsAppService` y su test.
- Mínimo de participantes por sorteo: **3** (decisión aprobada en FASE 0).
