# sms-bridge — Pasarela SMS (Amigo Secreto)

App Android independiente y mínima que convierte un teléfono propio en la pasarela SMS del backend: servidor HTTP solo en red local (puerto 8765 por defecto), token Bearer, permiso `SEND_SMS` en tiempo de ejecución, envío con `SmsManager` (multipart si hay varios segmentos) e idempotencia persistente para no duplicar SMS ante reintentos.

Sin dependencias externas (Java puro + API de Android). No forma parte de la app principal `mobile/` ni se publica en tiendas: se instala a mano en el teléfono pasarela.

```bash
export JAVA_HOME=$HOME/.jdks/jdk-17 ANDROID_HOME=$HOME/Android/Sdk
./gradlew assembleDebug
adb install app/build/outputs/apk/debug/app-debug.apk
```

Contrato HTTP, variables y puesta en marcha completa: ver `../docs/sms-android-gateway.md`.

Seguridad: escucha solo en la LAN, rechaza IPs que no sean privadas/loopback, exige token y nunca debe exponerse a internet ni con port-forwarding.
