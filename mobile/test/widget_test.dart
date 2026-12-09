import 'package:amigo_secreto/core/network/api_exception.dart';
import 'package:amigo_secreto/core/theme/app_theme.dart';
import 'package:amigo_secreto/features/auth/application/auth_providers.dart';
import 'package:amigo_secreto/features/auth/data/repositories/auth_repository.dart';
import 'package:amigo_secreto/features/dashboard/data/repositories/dashboard_repository.dart';
import 'package:amigo_secreto/features/draws/data/repositories/draws_repository.dart';
import 'package:amigo_secreto/features/draws/presentation/draw_form_screen.dart';
import 'package:amigo_secreto/features/notifications/data/repositories/notifications_repository.dart';
import 'package:amigo_secreto/features/notifications/presentation/notifications_screen.dart';
import 'package:amigo_secreto/main.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';

import 'support/fakes.dart';

Future<void> pumpApp(
  WidgetTester tester, {
  AuthRepository? authRepository,
}) async {
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        tokenStorageProvider.overrideWithValue(MemoryTokenStorage()),
        authRepositoryProvider.overrideWithValue(
          authRepository ?? FakeAuthRepository(),
        ),
        dashboardRepositoryProvider.overrideWithValue(
          FakeDashboardRepository(),
        ),
        drawsRepositoryProvider.overrideWithValue(FakeDrawsRepository()),
      ],
      child: const AmigoSecretoApp(),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('sin sesión muestra login y valida el formulario', (
    tester,
  ) async {
    await pumpApp(tester);

    expect(find.text('Ingresar'), findsOneWidget);

    await tester.tap(find.text('Ingresar'));
    await tester.pump();

    expect(find.text('El correo es obligatorio.'), findsOneWidget);
    expect(find.text('La contraseña es obligatoria.'), findsOneWidget);
  });

  testWidgets('login exitoso lleva al dashboard con navegación inferior', (
    tester,
  ) async {
    await pumpApp(tester);

    await tester.enterText(
      find.byType(TextFormField).at(0),
      'karla@example.com',
    );
    await tester.enterText(find.byType(TextFormField).at(1), 'secreto123');
    await tester.tap(find.text('Ingresar'));
    await tester.pumpAndSettle();

    expect(find.text('Hola, Karla'), findsOneWidget);
    expect(find.byType(NavigationBar), findsOneWidget);
    expect(find.text('Inicio'), findsWidgets);
    expect(find.text('Mis sorteos'), findsWidgets);
    expect(find.text('Participantes'), findsWidgets);
    expect(find.text('Perfil'), findsWidgets);
  });

  testWidgets(
    'login con credenciales inválidas muestra el error del servidor',
    (tester) async {
      await pumpApp(
        tester,
        authRepository: FakeAuthRepository(
          loginError: const ApiException(
            'Las credenciales no coinciden con nuestros registros.',
            statusCode: 422,
            errors: {
              'email': [
                'Las credenciales no coinciden con nuestros registros.',
              ],
            },
          ),
        ),
      );

      await tester.enterText(
        find.byType(TextFormField).at(0),
        'karla@example.com',
      );
      await tester.enterText(find.byType(TextFormField).at(1), 'incorrecta123');
      await tester.tap(find.text('Ingresar'));
      await tester.pumpAndSettle();

      expect(
        find.text('Las credenciales no coinciden con nuestros registros.'),
        findsOneWidget,
      );
      expect(find.text('Ingresar'), findsOneWidget);
    },
  );

  testWidgets('registro valida nombre y contraseñas coincidentes', (
    tester,
  ) async {
    await pumpApp(tester);

    await tester.tap(find.text('Crear una cuenta nueva'));
    await tester.pumpAndSettle();
    expect(find.text('Registrarme'), findsOneWidget);

    await tester.tap(find.text('Registrarme'));
    await tester.pump();
    expect(find.text('El nombre es obligatorio.'), findsOneWidget);
  });

  testWidgets('formulario de sorteo valida nombre y fecha', (tester) async {
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          drawsRepositoryProvider.overrideWithValue(FakeDrawsRepository()),
        ],
        child: MaterialApp(
          theme: AppTheme.light(),
          home: const DrawFormScreen(),
        ),
      ),
    );

    await tester.tap(find.text('Crear sorteo'));
    await tester.pump();
    expect(find.text('El nombre es obligatorio.'), findsOneWidget);

    await tester.enterText(find.byType(TextFormField).first, 'Navidad');
    await tester.tap(find.text('Crear sorteo'));
    await tester.pump();

    expect(find.text('Selecciona la fecha del intercambio.'), findsOneWidget);
  });

  testWidgets('panel de notificaciones muestra fallidos y reintenta', (
    tester,
  ) async {
    final fakeNotifications = FakeNotificationsRepository();

    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          drawsRepositoryProvider.overrideWithValue(FakeDrawsRepository()),
          notificationsRepositoryProvider.overrideWithValue(fakeNotifications),
        ],
        child: MaterialApp(
          theme: AppTheme.light(),
          home: const NotificationsScreen(drawId: 10),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Ana'), findsWidgets);
    expect(find.text('••• 8888'), findsOneWidget);
    expect(find.text('Canal: SMS'), findsOneWidget);
    expect(find.text('No se pudo entregar el mensaje.'), findsOneWidget);
    expect(find.textContaining('receiver'), findsNothing);

    await tester.ensureVisible(find.text('Reintentar'));
    await tester.tap(find.text('Reintentar'));
    await tester.pumpAndSettle();

    expect(fakeNotifications.retryCalls, [21]);
  });
}
