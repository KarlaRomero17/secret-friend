# WhatsApp Business Cloud API — puesta en marcha

> **Nota:** el canal por defecto del proyecto ahora es **SMS** (`ASSIGNMENT_CHANNEL=sms`, ver `docs/sms-android-gateway.md`) por el coste por mensaje de la Cloud API. Este canal queda como alternativa: se activa con `ASSIGNMENT_CHANNEL=whatsapp`.

Estado actual del canal WhatsApp: **modo simulación por defecto** (`WHATSAPP_MODE=simulation`). Sin credenciales de Meta configuradas no se envía ningún mensaje real; la cola procesa los jobs y marca las notificaciones como `simulated` con un ID ficticio `sim_…`. Este documento describe qué se necesita para pasar a producción.

**Corrección de destinatario (incluida en el cambio de canal):** una versión anterior enviaba el mensaje al teléfono del _receptor_ saludando al dador, lo que revelaba la asignación al destinatario equivocado. Ahora el mensaje va al teléfono del **dador** (`notification.participant`): `{{1}}` su primer nombre, `{{2}}` el primer nombre de su amigo secreto y `{{3}}` el evento.

## 1. Requisitos de Meta

1. **Cuenta Meta Business** verificada, con una app creada en [developers.facebook.com](https://developers.facebook.com).
2. En la app, agregar el producto **WhatsApp** (Cloud API). Esto crea un **WABA** (WhatsApp Business Account).
3. **Número de WhatsApp Business**: puede ser un número de prueba que asigna Meta (válido para pruebas, con destinatarios limitados) o un número real propio registrado para la empresa.
4. Obtén el **`phone_number_id`**: es el identificador del número emisor (distinto del número en sí), visible en WhatsApp → API Setup. Lo usa la URL de envío.
5. **Token de acceso permanente**: crear un **System User** en Business Settings, asignarle la app y el número, y generar un token con permiso `whatsapp_business_messaging`. Los tokens temporales de prueba caducan a las 24 horas: **no sirven para producción**.
6. **App Secret** de la app: se usa para validar la firma de los webhooks (`X-Hub-Signature-256`).

## 2. Plantilla de mensaje (obligatoria fuera de la ventana de 24 h)

WhatsApp solo permite mensajes libres dentro de las 24 h posteriores al último mensaje del usuario. Como el organizador inicia la conversación, se usa una **plantilla aprobada por Meta**.

Crear la plantilla en Meta Business (categoría sugerida: **Utility**), idioma español, con este texto y variables en este orden:

```text
Hola {{1}}, ¡ya se realizó el sorteo de Amigo Secreto!

La persona que te corresponde es {{2}} en el evento «{{3}}».

Recuerda mantenerlo en secreto y preparar una bonita sorpresa. ¡Feliz intercambio!
```

- `{{1}}` = nombre del participante que recibe el mensaje (dador)
- `{{2}}` = nombre de su amigo secreto
- `{{3}}` = nombre del evento

Esperar la aprobación de Meta antes de enviar en vivo. El nombre de la plantilla se configura en `WHATSAPP_TEMPLATE_NAME` (sin espacios, en minúsculas).

## 3. Webhook de estados

La app expone `https://TU-DOMINIO/webhooks/whatsapp`:

- **GET** de verificación: Meta envía `hub.mode`, `hub.verify_token` y `hub.challenge`. Configura el mismo token en `WHATSAPP_WEBHOOK_VERIFY_TOKEN`.
- **POST** de eventos: la app valida la firma HMAC con `WHATSAPP_APP_SECRET` y actualiza cada notificación a `sent`, `delivered`, `read` o `failed`.
- En el panel de la app de Meta, suscribir el webhook al campo **`messages`** del WABA.
- El servidor debe ser alcanzable por HTTPS público válido. En desarrollo local se puede usar un túnel (Cloudflare Tunnel/ngrok) apuntando al backend (`:8010`), pero **no** como solución permanente.

## 4. Variables de entorno (solo en el servidor)

| Variable | Uso |
|---|---|
| `WHATSAPP_MODE` | `simulation` (defecto) o `live` |
| `WHATSAPP_GRAPH_API_VERSION` | Versión de Graph API, p. ej. `v27.0` — verificar la vigente al activar |
| `WHATSAPP_TOKEN` | Token permanente del System User (secreto) |
| `WHATSAPP_PHONE_NUMBER_ID` | ID del número emisor |
| `WHATSAPP_APP_SECRET` | Secreto de la app para firmar webhooks |
| `WHATSAPP_WEBHOOK_VERIFY_TOKEN` | Token inventado para la verificación GET |
| `WHATSAPP_TEMPLATE_NAME` | Nombre de la plantilla aprobada |
| `WHATSAPP_TEMPLATE_LANGUAGE` | Código de idioma de la plantilla (`es`) |

Los tokens **nunca** van en Flutter ni en el repositorio; solo en el `.env` del servidor. Los logs registran únicamente el ID de notificación y los últimos 4 dígitos del teléfono.

## 5. Activación en vivo (checklist)

1. Plantilla creada y **aprobada**.
2. `.env` del servidor completo y `WHATSAPP_MODE=live`; reiniciar `backend` y `queue`.
3. Worker de cola activo (`docker compose up -d queue`): los envíos se procesan por jobs con hasta 3 intentos y backoff (10 s, 60 s, 300 s).
4. Probar primero con un número destinatario de la lista permitida del entorno de prueba de Meta.
5. En el panel de notificaciones de la app deben verse las transiciones `queued → sent → delivered/read`, o `failed` con el error de Meta.

## 6. Errores frecuentes de Meta

| Código | Significado habitual |
|---|---|
| 190 | Token inválido o caducado |
| 131030 | Destinatario fuera de la lista permitida (entorno de prueba) |
| 131047 | Fuera de la ventana de 24 h sin plantilla válida |
| 132000 / 132005 | Plantilla inexistente o idioma no coincidente |
| 80007 / 130429 | Límite de frecuencia: se reintenta con backoff |

## 7. Simulación (para demos y pruebas)

Con `WHATSAPP_MODE=simulation` todo el flujo funciona igual —sorteo, cola de envío, panel e historial— pero sin llamadas a Meta: cada notificación queda `simulated` con ID `sim_<uuid>`. Es el modo recomendado hasta tener la cuenta de Meta lista.
