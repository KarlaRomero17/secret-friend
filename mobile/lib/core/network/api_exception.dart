import 'package:dio/dio.dart';

class ApiException implements Exception {
  const ApiException(this.message, {this.statusCode, this.errors = const {}});

  final String message;
  final int? statusCode;
  final Map<String, List<String>> errors;

  String? fieldError(String field) => errors[field]?.firstOrNull;

  factory ApiException.fromDio(DioException error) {
    final response = error.response;
    final data = response?.data;

    if (data is Map<String, dynamic>) {
      final message = data['message'];
      final rawErrors = data['errors'];

      return ApiException(
        message is String ? message : 'Respuesta inesperada del servidor.',
        statusCode: response?.statusCode,
        errors: rawErrors is Map<String, dynamic>
            ? rawErrors.map(
                (key, value) => MapEntry(
                  key,
                  value is List
                      ? value.map((e) => e.toString()).toList()
                      : [value.toString()],
                ),
              )
            : const {},
      );
    }

    final friendlyMessage = switch (error.type) {
      DioExceptionType.connectionTimeout ||
      DioExceptionType.sendTimeout ||
      DioExceptionType.receiveTimeout =>
        'La conexión tardó demasiado. Revisa tu internet e inténtalo de nuevo.',
      DioExceptionType.connectionError =>
        'No fue posible conectar con el servidor. Revisa tu conexión.',
      _ => 'Ocurrió un error inesperado. Inténtalo de nuevo.',
    };

    return ApiException(friendlyMessage, statusCode: response?.statusCode);
  }

  @override
  String toString() => message;
}
