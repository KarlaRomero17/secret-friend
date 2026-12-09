# Release móvil (Android / iOS)

## Android

### Firma de producción (una sola vez)

El repo está preparado para firmar con `android/key.properties` (ignorado por git). **No se incluye ninguna credencial**: genera tu keystore y guárdala con respaldo seguro, porque sin ella no podrás publicar actualizaciones de una app ya publicada.

```bash
cd mobile/android
keytool -genkey -v -keystore amigo-secreto-release.jks -storetype JKS \
  -keyalg RSA -keysize 2048 -validity 10000 -alias amigo-secreto
cp key.properties.example key.properties
# Edita key.properties: contraseñas y storeFile con la RUTA ABSOLUTA al .jks
```

Si no existe `key.properties`, el build usa la firma debug de la plantilla (solo desarrollo): el artefacto local `app-release.apk` generado en este entorno está firmado así y **no** es válido para publicar.

### Compilar la release

La URL de la API va siempre por `--dart-define` y en producción debe ser HTTPS:

```bash
cd mobile
flutter build apk --release \
  --dart-define=API_BASE_URL=https://TU-DOMINIO/api/v1

# Para Google Play se prefiere el App Bundle:
flutter build appbundle --release \
  --dart-define=API_BASE_URL=https://TU-DOMINIO/api/v1
```

Verifica la firma antes de distribuir (el DN **no** debe decir `Android Debug`):

```bash
apksigner verify --print-certs build/app/outputs/flutter-apk/app-release.apk
```

Sube la versión en `pubspec.yaml` (`version: 1.0.1+2`, etc.) en cada publicación. El `applicationId` actual es `com.amigosecreto.amigo_secreto`; si el dominio cambia, cámbialo **antes** de la primera publicación.

## iOS (preparación)

La carpeta `ios/` ya está generada en el repo con:

- Nombre visible: **Amigo Secreto** (`CFBundleDisplayName`).
- Iconos generados desde el maestro `assets/icon/icon-1024.png`.
- Esquema de deep link `amigosecreto` registrado en `Info.plist` (el correo de restablecimiento abre la app).
- Bundle ID `com.amigosecreto.amigoSecreto`.

Para compilar en iOS se requiere un **Mac con Xcode** (en Linux no es posible):

```bash
cd mobile/ios && pod install
# En Xcode: seleccionar Team de firma, Bundle ID propio si aplica,
# y Archive para distribuir. Cambia el Bundle ID a un dominio que controles
# antes de publicar en App Store.
flutter build ios --release \
  --dart-define=API_BASE_URL=https://TU-DOMINIO/api/v1
```

Recomendado a futuro: universal links HTTPS (`https://TU-DOMINIO/...`) en lugar del esquema propio, para que el enlace del correo abra siempre la app instalada.

## Checklist de release

- [ ] Servidor en producción con HTTPS y `/api/v1/health` OK (ver `docs/deployment.md`).
- [ ] `APP_URL` y deep links correctos; correo de prueba recibido.
- [ ] WhatsApp: `simulation` para la demo o `live` tras aprobar plantilla (ver `docs/whatsapp-setup.md`).
- [ ] Keystore de Android generado y respaldado; `apksigner` no muestra `Android Debug`.
- [ ] Versión de `pubspec.yaml` incrementada.
- [ ] Prueba en un dispositivo real con la URL HTTPS de producción (el emulador usa `10.0.2.2`, no aplica en release).
