# Despliegue en producción (backend)

Stack de producción con Docker Compose (`docker-compose.prod.yml`): PostgreSQL 17 (sin puerto público), PHP-FPM 8.3 con vendor optimizado sin dependencias de desarrollo, Nginx para estáticos/PHP, y worker de colas. El código viaja **dentro de las imágenes** (sin bind-mounts del host).

## Requisitos del servidor

- Linux con Docker Engine y Compose v2.
- Un dominio con DNS apuntando al servidor y **HTTPS** (TLS) — obligatorio: contraseñas, tokens de sesión y credenciales de WhatsApp no deben viajar por HTTP.
- Puertos 80/443 abiertos (o el proxy TLS que elijas en el host).

## Puesta en marcha

```bash
git clone <repo> amigo-secreto && cd amigo-secreto

# 1) Entorno de producción (nunca commitear el .env real)
cp .env.production.example .env
# Edita .env: POSTGRES_PASSWORD fuerte, APP_URL=https://TU-DOMINIO,
# MAIL_* de tu SMTP, y deja WHATSAPP_MODE=simulation al inicio.

# 2) APP_KEY (en el servidor, no en el repo):
printf "base64:%s\n" "$(openssl rand -base64 32)"
# Pega la salida en APP_KEY= del .env

# 3) Construir y levantar
docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml up -d
```

El contenedor `backend` ejecuta las migraciones al arrancar (`RUN_MIGRATIONS=true`); `queue` no migra. Verifica:

```bash
curl https://TU-DOMINIO/api/v1/health   # {"status":"ok"}
curl https://TU-DOMINIO/up              # Laravel health
docker compose -f docker-compose.prod.yml logs -f backend queue
```

## HTTPS / reverse proxy

El servicio `web` (Nginx) escucha el puerto `HTTP_PORT` (defecto 80). Opciones:

- **Caddy en el host** (recomendado por simplicidad): publica solo `127.0.0.1:8080` (`HTTP_PORT=127.0.0.1:8080` en `.env`) y un `Caddyfile` con `TU-DOMINIO { reverse_proxy 127.0.0.1:8080 }` obtiene certificados automáticamente.
- **Nginx del host + certbot**: mismo principio, proxy inverso hacia `127.0.0.1:8080`.

No expongas el puerto 80 en claro como única vía: la app móvil debe apuntar siempre a `https://…`.

El webhook de WhatsApp quedará en `https://TU-DOMINIO/webhooks/whatsapp` (ver `docs/whatsapp-setup.md`).

## Actualizaciones

```bash
git pull
docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml up -d   # migraciones automáticas en backend
docker compose -f docker-compose.prod.yml restart queue
curl https://TU-DOMINIO/api/v1/health
```

Para volver atrás: `git checkout <commit-anterior>`, reconstruir y levantar de nuevo. Ojo: las migraciones ya aplicadas no se revierten solas; haz backup antes de actualizar.

## Backups

```bash
# Base de datos (ejemplo, ajusta credenciales desde tu .env)
docker compose -f docker-compose.prod.yml exec -T db \
  pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB" > backup-$(date +%F).sql

# Volumen de storage de la app si acumula archivos en el futuro
docker volume ls | grep secret-friend-prod
```

Programa copias periódicas fuera del servidor y prueba una restauración antes del primer intercambio real.

## Notas

- `APP_DEBUG=false` siempre en producción.
- `WHATSAPP_MODE=simulation` hasta completar `docs/whatsapp-setup.md`; cambiar a `live` exige reiniciar `backend` y `queue`.
- Los secretos viven solo en el `.env` del servidor.
