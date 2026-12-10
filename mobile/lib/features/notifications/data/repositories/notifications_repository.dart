import 'package:amigo_secreto/core/network/api_exception.dart';
import 'package:amigo_secreto/core/network/api_providers.dart';
import 'package:amigo_secreto/core/network/api_response.dart';
import 'package:amigo_secreto/features/notifications/data/models/notification_item.dart';
import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

final notificationsRepositoryProvider = Provider<NotificationsRepository>(
  (ref) => NotificationsRepositoryImpl(dio: ref.watch(apiClientProvider).dio),
);

abstract interface class NotificationsRepository {
  Future<List<NotificationItem>> list(int drawId);

  /// Pone en cola los envíos pendientes. Devuelve cuántos se despacharon.
  Future<int> notify(int drawId);

  Future<NotificationItem> retry(int drawId, int notificationId);

  Future<NotificationItem> markShared(int drawId, int notificationId);
}

class NotificationsRepositoryImpl implements NotificationsRepository {
  NotificationsRepositoryImpl({required this._dio});

  final Dio _dio;

  @override
  Future<List<NotificationItem>> list(int drawId) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/draws/$drawId/notifications',
      );
      return dataList(response)
          .map(NotificationItem.fromJson)
          .toList(growable: false);
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } on FormatException {
      throw const ApiException('Respuesta inesperada del servidor.');
    }
  }

  @override
  Future<int> notify(int drawId) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        '/draws/$drawId/notify',
        data: {},
      );
      final dispatched = dataMap(response)['dispatched_count'];
      return (dispatched as num?)?.toInt() ?? 0;
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } on FormatException {
      throw const ApiException('Respuesta inesperada del servidor.');
    }
  }

  @override
  Future<NotificationItem> retry(int drawId, int notificationId) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        '/draws/$drawId/notifications/$notificationId/retry',
        data: {},
      );
      return NotificationItem.fromJson(dataMap(response));
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } on FormatException {
      throw const ApiException('Respuesta inesperada del servidor.');
    }
  }

  @override
  Future<NotificationItem> markShared(int drawId, int notificationId) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        '/draws/$drawId/notifications/$notificationId/mark-shared',
        data: {},
      );
      return NotificationItem.fromJson(dataMap(response));
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } on FormatException {
      throw const ApiException('Respuesta inesperada del servidor.');
    }
  }
}
