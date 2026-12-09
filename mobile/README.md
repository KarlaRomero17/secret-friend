# Amigo Secreto — App móvil (Flutter)

App Android de la organizadora: autenticación, dashboard, sorteos, participantes, exclusiones, sorteo privado y panel de notificaciones por WhatsApp (en simulación hasta configurar Meta en el servidor; ver `docs/whatsapp-setup.md`).

## Ejecutar

```bash
flutter emulators --launch amigo_pixel   # o conecta un dispositivo
flutter run
```

Por defecto la API es `http://10.0.2.2:8010/api/v1` (válida en el emulador Android). Para dispositivo físico:

```bash
adb reverse tcp:8010 tcp:8010
flutter run --dart-define=API_BASE_URL=http://127.0.0.1:8010/api/v1
```

El backend debe estar levantado con Docker (`docker compose up -d db backend queue` desde la raíz del repo).

## Navegación y pantallas

- Guardas de sesión con GoRouter: sin sesión → login; con sesión → `/inicio`. Splash mientras se restaura el token.
- Barra inferior (StatefulShellRoute): **Inicio**, **Mis sorteos**, **Participantes**, **Perfil**.
- Auth: login, registro, recuperación y restablecer contraseña (token del correo, con deep link `amigosecreto://app/reset-password`).
- Sorteos: listado con filtros por estado, crear/editar (fecha con selector), detalle, participantes (alta/edición/baja E.164), exclusiones, confirmar sorteo y resultado **sin mostrar asignaciones**.
- Tras sortear, la UI bloquea edición de datos/participantes/exclusiones (el servidor también responde 409).

## Estructura

```
lib/
  core/
    router/         GoRouter + guardas + shell inferior
    theme/          Material 3 (rosa pastel, crema y dorado)
    network/        Dio + interceptor Bearer, secure storage, errores, providers
    utils/          formatos de fecha/dinero y teléfono E.164
  features/
    auth/ dashboard/ draws/ participants/ exclusions/ notifications/ profile/
  shared/widgets/   estados de carga/error/vacío, botones, tarjetas
test/               fakes (repositorios/HTTP/token) y pruebas de UI y datos
```

## Pruebas y build

```bash
flutter analyze && flutter test
flutter build apk --debug
```
