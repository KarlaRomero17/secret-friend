# Canal SMS por pasarela Android propia

Estado actual: **canal SMS por defecto** (`ASSIGNMENT_CHANNEL=sms`) en **modo simulación** (`SMS_GATEWAY_MODE=simulation`). Sin la pasarela no se envía ningún SMS real: los jobs marcan las notificaciones como `simulated`. Este documento describe cómo activar el envío real usando un teléfono Android propio como pasarela (sin coste por mensaje, a diferencia de WhatsApp Cloud API).

## 1. Arquitectura

```
┌──────────────────────────────┐      red local (Wi-Fi)       ┌────────────────────┐
│ Backend Laravel (queue)      │  POST /send  Bearer <token>  │ Teléfono Android   │
│ AndroidSmsService            │ ───────────────────────────▶ │  app sms-bridge/   │
│                              │ ◀─────────────────────────── │  ServerSocket      │
└──────────────────────────────┘  {"status":"sent", ...}      │  SmsManager → SIM  │
                                                              └────────────────────┘
```

- El mensaje llega **al teléfono del dador** (`notification.participant`), que es quien debe descubrir en privado a su amigo secreto. La asignación solo se resuelve en el servidor; ningún endpoint ni pantalla la expone.
- La pasarela escucha **solo en red local**: rechaza clientes que no sean loopback o IPs privadas, exige token Bearer en tiempo constante y nunca debe exponerse a internet ni con port-forwarding.
- Un reintento tras un timeout **no duplica** el SMS: la pasarela guarda `idempotency_key → provider_message_id` de forma persistente y responde el mismo id sin reenviar.

## 2. Instalar la pasarela en el teléfono

Requisitos: Android 8.0+ (API 26), misma red Wi-Fi que la PC/servidor, y un chip con saldo para SMS (si tu plan cobra por SMS, el coste es el de un SMS normal, no el de una API).

```bash
# En la PC de desarrollo (APK de depuración ya generado en sms-bridge/):
#   sms-bridge/app/build/outputs/apk/debug/app-debug.apk
# Para reconstruirlo:
cd sms-bridge && ./gradlew assembleDebug
adb install app/build/outputs/apk/debug/app-debug.apk   # con el teléfono por USB
```

En el teléfono:

1. Abre **Amigo Secreto SMS**.
2. Toca **Permitir enviar SMS** y concede el permiso.
3. Escribe el **token**: el mismo valor de `SMS_GATEWAY_TOKEN` en `backend/.env` (genéralo una vez con `openssl rand -hex 32` y cópialo en ambos sitios; nunca lo subas al repo).
4. Deja el puerto por defecto (**8765**) o elige otro.
5. Toca **Iniciar pasarela**. La pantalla muestra la **IP local del teléfono** (reserva esa IP en tu router para que no cambie) y la URL exacta a configurar.
6. En ajustes del teléfono, **excluye la app de la optimización de batería** (nombre habitual por marca) para que Android no la duerma.

La app no necesita cuenta ni internet: solo escucha en la LAN y envía SMS por la SIM.

## 3. Variables del backend (`backend/.env`)

| Variable | Uso |
|---|---|
| `ASSIGNMENT_CHANNEL` | `sms` (defecto) o `whatsapp` |
| `SMS_GATEWAY_MODE` | `simulation` (defecto, nunca llama) o `live` |
| `SMS_GATEWAY_URL` | `http://<IP-LAN-del-teléfono>:8765/send` |
| `SMS_GATEWAY_TOKEN` | El mismo token que lleva la app (secreto) |
| `SMS_GATEWAY_TIMEOUT_SECONDS` | Timeout HTTP (defecto 30; siempre menor que el timeout del job, 90 s) |

La simulación no es un canal aparte: cada driver tiene su modo. Con `ASSIGNMENT_CHANNEL=sms` y `SMS_GATEWAY_MODE=simulation` todo el flujo (sorteo, cola, panel) funciona sin enviar nada.

En la PC de desarrollo, el contenedor `queue` alcanza al teléfono por su IP LAN del mismo Wi-Fi. Si la pasarela corriera en el host (p. ej. el emulador), la URL sería `http://host.docker.internal:8765/send` (ya hay `extra_hosts: host-gateway` en el compose de desarrollo).

## 4. Contrato HTTP (backend → pasarela)

Petición:

```http
POST /send
Authorization: Bearer <token>
Content-Type: application/json

{"to":"+503...","message":"Hola ...","notification_id":123,"idempotency_key":"notification-123"}
```

Respuestas:

| Respuesta | Significado | Comportamiento del backend |
|---|---|---|
| `200 {"status":"sent","provider_message_id":"..."}` | SMS aceptado por el radio | `status=sent`, `provider_message_id`, `sent_at`; `delivered/read` quedan en null |
| `400` | JSON inválido, campos faltantes o mensaje demasiado largo | `failed` **no reintentable** |
| `401` | Token incorrecto | `failed` no reintentable |
| `403` | Cliente fuera de la red local | `failed` no reintentable |
| `503` | Sin permiso, radio no listo/cayó, o envío en curso con la misma clave | `failed` **reintentable** (backoff 10/60/300 s) |
| sin conexión / timeout | Pasarela inalcanzable | `failed` reintentable |

El mensaje SMS es texto plano:

```text
Hola {primerNombreDador}: tu amigo secreto en {evento} es {primerNombreReceptor}. Que sea un secreto.
```

Si supera **320 caracteres** no se trunca: la notificación queda `failed` no reintentable con un error claro (acorta el nombre del evento). Ten en cuenta los segmentos: en GSM-7 caben 160 caracteres por segmento (153 en mensajes concatenados); si el texto lleva tildes fuera del alfabeto GSM-7 o `ñ`/`¿`, pasa a UCS-2 (70/67 por segmento) y pueden contarse más segmentos. Un mensaje típico con ese formato usa 1–2 segmentos (`SmsManager.divideMessage`/`sendMultipartTextMessage` se encargan).

## 5. Activación en vivo y prueba guiada

1. Pasarela instalada, con permiso concedido y servicio iniciado; IP reservada en el router.
2. `SMS_GATEWAY_URL`, `SMS_GATEWAY_TOKEN` y `SMS_GATEWAY_MODE=live` en `backend/.env`; reiniciar `backend` y `queue`.
3. **Primera prueba**: un solo SMS a tu propio número (participante de prueba con tu número, sorteo de 3 personas controladas) y revisa el panel de notificaciones: debe quedar `sent` con `attempts=1`, canal `sms`.
4. Repite el envío de esa notificación (Reintentar en el panel): debe responder que ya fue enviada y **no** llegar un segundo SMS.
5. Apaga el Wi-Fi del teléfono un momento y reintenta una notificación fallida: debe quedar `failed` reintentable y recuperarse al volver la red.
6. Recién entonces, sorteo real pequeño con los números de la familia.

En los logs solo se registra `notification_id`, canal, últimos 4 dígitos del teléfono y `provider_message_id`; nunca el teléfono completo, el mensaje ni el token.

## 6. Problemas frecuentes de la pasarela

| Síntoma | Causa habitual |
|---|---|
| Backend: "No se pudo conectar con la pasarela SMS" (reintentable) | IP/puerto incorrectos, teléfono dormido (optimización de batería) o Wi-Fi distinto |
| `401` | Token distinto entre la app y `backend/.env` |
| `503 permission_denied` | Sin permiso de SMS concedido en la app |
| `503 radio_timeout` / `radio_error` | Sin señal, SIM sin saldo o modo avión |
| El teléfono cambia de IP | No reservaste la IP en el router/DHCP |
| Llega el SMS pero el panel dice `failed` reintentable | Se cortó la respuesta tras enviar; el reintento usa la misma `idempotency_key` y la pasarela devuelve el mismo `provider_message_id` sin duplicar |

## 7. Cuándo volver a WhatsApp

El canal WhatsApp (Meta Cloud API) sigue disponible con `ASSIGNMENT_CHANNEL=whatsapp` (`docs/whatsapp-setup.md`) para el caso en que el teléfono pasarela no esté disponible. Ambos canales comparten jobs, reintentos y panel; el SMS no genera estados `delivered`/`read`.
