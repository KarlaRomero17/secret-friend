import 'package:amigo_secreto/core/network/api_exception.dart';
import 'package:amigo_secreto/core/network/api_providers.dart';
import 'package:amigo_secreto/core/network/api_response.dart';
import 'package:amigo_secreto/features/exclusions/data/models/draw_exclusion_item.dart';
import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

final exclusionsRepositoryProvider = Provider<ExclusionsRepository>(
  (ref) => ExclusionsRepositoryImpl(dio: ref.watch(apiClientProvider).dio),
);

abstract interface class ExclusionsRepository {
  Future<List<DrawExclusionItem>> list(int drawId);

  Future<DrawExclusionItem> create(
    int drawId,
    int participantId,
    int excludedParticipantId,
  );

  Future<void> delete(int drawId, int exclusionId);
}

class ExclusionsRepositoryImpl implements ExclusionsRepository {
  ExclusionsRepositoryImpl({required this._dio});

  final Dio _dio;

  @override
  Future<List<DrawExclusionItem>> list(int drawId) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/draws/$drawId/exclusions',
      );
      return dataList(response)
          .map(DrawExclusionItem.fromJson)
          .toList(growable: false);
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } on FormatException {
      throw const ApiException('Respuesta inesperada del servidor.');
    }
  }

  @override
  Future<DrawExclusionItem> create(
    int drawId,
    int participantId,
    int excludedParticipantId,
  ) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        '/draws/$drawId/exclusions',
        data: {
          'participant_id': participantId,
          'excluded_participant_id': excludedParticipantId,
        },
      );
      return DrawExclusionItem.fromJson(dataMap(response));
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } on FormatException {
      throw const ApiException('Respuesta inesperada del servidor.');
    }
  }

  @override
  Future<void> delete(int drawId, int exclusionId) async {
    try {
      await _dio.delete<void>('/draws/$drawId/exclusions/$exclusionId');
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    }
  }
}
