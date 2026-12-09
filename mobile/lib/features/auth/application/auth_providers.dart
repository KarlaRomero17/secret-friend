import 'package:amigo_secreto/core/network/api_providers.dart';
import 'package:amigo_secreto/features/auth/data/repositories/auth_repository.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

export 'package:amigo_secreto/core/network/api_providers.dart'
    show apiClientProvider, tokenStorageProvider;

final authRepositoryProvider = Provider<AuthRepository>(
  (ref) => AuthRepositoryImpl(
    dio: ref.watch(apiClientProvider).dio,
    tokenStorage: ref.watch(tokenStorageProvider),
  ),
);
