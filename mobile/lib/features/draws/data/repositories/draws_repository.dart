import 'package:amigo_secreto/core/network/api_exception.dart';
import 'package:amigo_secreto/core/network/api_providers.dart';
import 'package:amigo_secreto/core/network/api_response.dart';
import 'package:amigo_secreto/core/utils/formatters.dart';
import 'package:amigo_secreto/features/draws/data/models/draw_item.dart';
import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

final drawsRepositoryProvider = Provider<DrawsRepository>(
  (ref) => DrawsRepositoryImpl(dio: ref.watch(apiClientProvider).dio),
);

abstract interface class DrawsRepository {
  Future<List<DrawItem>> list({String? status});

  Future<DrawItem> getById(int id);

  Future<DrawItem> create({
    required String name,
    required String? description,
    required DateTime eventDate,
    required double? budget,
  });

  Future<DrawItem> update(
    int id, {
    String? name,
    String? description,
    DateTime? eventDate,
    double? budget,
  });

  Future<void> delete(int id);

  Future<DrawItem> execute(int id);

  Future<DrawItem> redraw(int id);
}

class DrawsRepositoryImpl implements DrawsRepository {
  DrawsRepositoryImpl({required this._dio});

  final Dio _dio;

  @override
  Future<List<DrawItem>> list({String? status}) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/draws',
        queryParameters: status == null ? null : {'status': status},
      );
      return dataList(response).map(DrawItem.fromJson).toList(growable: false);
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } on FormatException {
      throw const ApiException('Respuesta inesperada del servidor.');
    }
  }

  @override
  Future<DrawItem> getById(int id) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>('/draws/$id');
      return DrawItem.fromJson(dataMap(response));
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } on FormatException {
      throw const ApiException('Respuesta inesperada del servidor.');
    }
  }

  @override
  Future<DrawItem> create({
    required String name,
    required String? description,
    required DateTime eventDate,
    required double? budget,
  }) {
    return _post('/draws', {
      'name': name,
      'description': description,
      'event_date': Formatters.dateInput(eventDate),
      'budget': budget,
    });
  }

  @override
  Future<DrawItem> update(
    int id, {
    String? name,
    String? description,
    DateTime? eventDate,
    double? budget,
  }) async {
    final payload = <String, dynamic>{};
    if (name != null) payload['name'] = name;
    if (description != null) payload['description'] = description;
    if (eventDate != null) {
      payload['event_date'] = Formatters.dateInput(eventDate);
    }
    if (budget != null) payload['budget'] = budget;

    try {
      final response = await _dio.patch<Map<String, dynamic>>(
        '/draws/$id',
        data: payload,
      );
      return DrawItem.fromJson(dataMap(response));
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } on FormatException {
      throw const ApiException('Respuesta inesperada del servidor.');
    }
  }

  @override
  Future<void> delete(int id) async {
    try {
      await _dio.delete<void>('/draws/$id');
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    }
  }

  @override
  Future<DrawItem> execute(int id) => _post('/draws/$id/draw', {});

  @override
  Future<DrawItem> redraw(int id) => _post('/draws/$id/redraw', {});

  Future<DrawItem> _post(String path, Map<String, dynamic> payload) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        path,
        data: payload,
      );
      return DrawItem.fromJson(dataMap(response));
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } on FormatException {
      throw const ApiException('Respuesta inesperada del servidor.');
    }
  }
}
