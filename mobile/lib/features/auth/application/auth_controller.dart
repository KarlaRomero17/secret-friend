import 'package:amigo_secreto/core/network/api_exception.dart';
import 'package:amigo_secreto/features/auth/application/auth_providers.dart';
import 'package:amigo_secreto/features/auth/data/models/app_user.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

final authControllerProvider = AsyncNotifierProvider<AuthController, AppUser?>(
  AuthController.new,
);

class AuthController extends AsyncNotifier<AppUser?> {
  @override
  Future<AppUser?> build() async {
    String? token;
    try {
      token = await ref.read(tokenStorageProvider).read();
    } catch (_) {
      return null;
    }
    if (token == null || token.isEmpty) return null;

    try {
      return await ref.read(authRepositoryProvider).me();
    } on ApiException catch (error) {
      if (error.statusCode == 401) {
        await ref.read(tokenStorageProvider).delete();
      }
      return null;
    } catch (_) {
      return null;
    }
  }

  Future<void> login(String email, String password) async {
    state = const AsyncLoading();
    try {
      final session = await ref
          .read(authRepositoryProvider)
          .login(email: email, password: password);
      state = AsyncData(session.user);
    } catch (error, stackTrace) {
      state = AsyncError(error, stackTrace);
      rethrow;
    }
  }

  Future<void> register(String name, String email, String password) async {
    state = const AsyncLoading();
    try {
      final session = await ref
          .read(authRepositoryProvider)
          .register(name: name, email: email, password: password);
      state = AsyncData(session.user);
    } catch (error, stackTrace) {
      state = AsyncError(error, stackTrace);
      rethrow;
    }
  }

  Future<void> logout() async {
    try {
      await ref.read(authRepositoryProvider).logout();
    } catch (_) {
      await ref.read(tokenStorageProvider).delete();
    } finally {
      state = const AsyncData(null);
    }
  }
}
