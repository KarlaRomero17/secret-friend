import 'package:amigo_secreto/core/constants/app_config.dart';
import 'package:amigo_secreto/core/network/token_storage.dart';
import 'package:dio/dio.dart';

/// Cliente HTTP único de la app.
///
/// Adjunta el token Bearer desde el almacenamiento seguro y limpia la
/// sesión local cuando el servidor responde 401 a una petición que sí
/// llevaba token. Nunca registra cabeceras ni tokens.
class ApiClient {
  ApiClient({
    required TokenStorage tokenStorage,
    Dio? dio,
    String? baseUrl,
    this.onUnauthorized,
  }) : tokenStorage = tokenStorage,
       dio =
           dio ??
           Dio(
             BaseOptions(
               baseUrl: baseUrl ?? AppConfig.apiBaseUrl,
               connectTimeout: const Duration(seconds: 10),
               receiveTimeout: const Duration(seconds: 20),
               headers: const {'Accept': 'application/json'},
             ),
           ) {
    this.dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          final token = await tokenStorage.read();
          if (token != null && token.isNotEmpty) {
            options.headers['Authorization'] = 'Bearer $token';
          }
          handler.next(options);
        },
        onError: (error, handler) async {
          final hadToken = error.requestOptions.headers.containsKey(
            'Authorization',
          );
          if (error.response?.statusCode == 401 && hadToken) {
            await tokenStorage.delete();
            onUnauthorized?.call();
          }
          handler.next(error);
        },
      ),
    );
  }

  final Dio dio;
  final TokenStorage tokenStorage;
  final void Function()? onUnauthorized;
}
