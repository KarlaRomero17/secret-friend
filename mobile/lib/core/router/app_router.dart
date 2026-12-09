import 'package:amigo_secreto/core/router/app_shell.dart';
import 'package:amigo_secreto/features/auth/application/auth_controller.dart';
import 'package:amigo_secreto/features/auth/data/models/app_user.dart';
import 'package:amigo_secreto/features/auth/presentation/login_screen.dart';
import 'package:amigo_secreto/features/auth/presentation/password_recovery_screens.dart';
import 'package:amigo_secreto/features/auth/presentation/register_screen.dart';
import 'package:amigo_secreto/features/auth/presentation/splash_screen.dart';
import 'package:amigo_secreto/features/dashboard/presentation/dashboard_screen.dart';
import 'package:amigo_secreto/features/draws/presentation/draw_detail_screen.dart';
import 'package:amigo_secreto/features/draws/presentation/draw_execution_screens.dart';
import 'package:amigo_secreto/features/draws/presentation/draw_form_screen.dart';
import 'package:amigo_secreto/features/draws/presentation/draw_list_screen.dart';
import 'package:amigo_secreto/features/exclusions/presentation/exclusions_screen.dart';
import 'package:amigo_secreto/features/notifications/presentation/notifications_screen.dart';
import 'package:amigo_secreto/features/participants/presentation/participants_screen.dart';
import 'package:amigo_secreto/features/participants/presentation/participants_tab_screen.dart';
import 'package:amigo_secreto/features/profile/presentation/profile_screen.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

class _AuthRefreshNotifier extends ChangeNotifier {
  _AuthRefreshNotifier(Ref ref) {
    _subscription = ref.listen<AsyncValue<AppUser?>>(
      authControllerProvider,
      (_, _) => notifyListeners(),
    );
  }

  late final ProviderSubscription<AsyncValue<AppUser?>> _subscription;

  @override
  void dispose() {
    _subscription.close();
    super.dispose();
  }
}

bool _isAuthRoute(String location) =>
    location == '/login' ||
    location == '/register' ||
    location == '/forgot-password' ||
    location == '/reset-password';

int _intParam(GoRouterState state, String name) =>
    int.parse(state.pathParameters[name]!);

final appRouterProvider = Provider<GoRouter>((ref) {
  final refresh = _AuthRefreshNotifier(ref);
  ref.onDispose(refresh.dispose);

  return GoRouter(
    initialLocation: '/splash',
    refreshListenable: refresh,
    redirect: (context, state) {
      final auth = ref.read(authControllerProvider);
      final location = state.matchedLocation;

      if (auth.isLoading) {
        if (location == '/splash' || _isAuthRoute(location)) return null;
        return '/splash';
      }

      final user = auth.value;

      if (user == null) {
        return _isAuthRoute(location) ? null : '/login';
      }

      if (_isAuthRoute(location) || location == '/splash' || location == '/') {
        return '/inicio';
      }

      return null;
    },
    routes: [
      GoRoute(path: '/', redirect: (_, _) => '/inicio'),
      GoRoute(path: '/splash', builder: (_, _) => const SplashScreen()),
      GoRoute(path: '/login', builder: (_, _) => const LoginScreen()),
      GoRoute(path: '/register', builder: (_, _) => const RegisterScreen()),
      GoRoute(
        path: '/forgot-password',
        builder: (_, _) => const ForgotPasswordScreen(),
      ),
      GoRoute(
        path: '/reset-password',
        builder: (_, state) => ResetPasswordScreen(
          initialToken: state.uri.queryParameters['token'],
          initialEmail: state.uri.queryParameters['email'],
        ),
      ),
      StatefulShellRoute.indexedStack(
        builder: (_, _, navigationShell) =>
            AppShell(navigationShell: navigationShell),
        branches: [
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/inicio',
                builder: (_, _) => const DashboardScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/sorteos',
                builder: (_, _) => const DrawListScreen(),
                routes: [
                  GoRoute(
                    path: 'nuevo',
                    builder: (_, _) => const DrawFormScreen(),
                  ),
                  GoRoute(
                    path: ':id',
                    builder: (_, state) =>
                        DrawDetailScreen(drawId: _intParam(state, 'id')),
                    routes: [
                      GoRoute(
                        path: 'editar',
                        builder: (_, state) =>
                            DrawFormScreen(drawId: _intParam(state, 'id')),
                      ),
                      GoRoute(
                        path: 'participantes',
                        builder: (_, state) =>
                            ParticipantsScreen(drawId: _intParam(state, 'id')),
                        routes: [
                          GoRoute(
                            path: 'nuevo',
                            builder: (_, state) => ParticipantFormScreen(
                              drawId: _intParam(state, 'id'),
                            ),
                          ),
                          GoRoute(
                            path: ':participantId/editar',
                            builder: (_, state) => ParticipantFormScreen(
                              drawId: _intParam(state, 'id'),
                              participantId: _intParam(state, 'participantId'),
                            ),
                          ),
                        ],
                      ),
                      GoRoute(
                        path: 'exclusiones',
                        builder: (_, state) =>
                            ExclusionsScreen(drawId: _intParam(state, 'id')),
                      ),
                      GoRoute(
                        path: 'sortear',
                        builder: (_, state) => DrawConfirmationScreen(
                          drawId: _intParam(state, 'id'),
                        ),
                      ),
                      GoRoute(
                        path: 'resultado',
                        builder: (_, state) =>
                            DrawResultScreen(drawId: _intParam(state, 'id')),
                      ),
                      GoRoute(
                        path: 'notificaciones',
                        builder: (_, state) =>
                            NotificationsScreen(drawId: _intParam(state, 'id')),
                      ),
                    ],
                  ),
                ],
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/participantes',
                builder: (_, _) => const ParticipantsTabScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/perfil',
                builder: (_, _) => const ProfileScreen(),
              ),
            ],
          ),
        ],
      ),
    ],
  );
});
