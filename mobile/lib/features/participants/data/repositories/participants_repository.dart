import 'package:amigo_secreto/core/network/api_exception.dart';
import 'package:amigo_secreto/core/network/api_providers.dart';
import 'package:amigo_secreto/core/network/api_response.dart';
import 'package:amigo_secreto/features/participants/data/models/participant_item.dart';
import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

final participantsRepositoryProvider = Provider<ParticipantsRepository>(
  (ref) => ParticipantsRepositoryImpl(dio: ref.watch(apiClientProvider).dio),
);

abstract interface class ParticipantsRepository {
  Future<List<ParticipantItem>> list(int drawId);

  Future<ParticipantItem> create(int drawId, String name, String phone);

  Future<ParticipantItem> update(
    int drawId,
    int participantId,
    String name,
    String phone,
  );

  Future<void> delete(int drawId, int participantId);
}

class ParticipantsRepositoryImpl implements ParticipantsRepository {
  ParticipantsRepositoryImpl({required this._dio});

  final Dio _dio;

  @override
  Future<List<ParticipantItem>> list(int drawId) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/draws/$drawId/participants',
      );
      return dataList(response)
          .map(ParticipantItem.fromJson)
          .toList(growable: false);
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } on FormatException {
      throw const ApiException('Respuesta inesperada del servidor.');
    }
  }

  @override
  Future<ParticipantItem> create(int drawId, String name, String phone) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        '/draws/$drawId/participants',
        data: {'name': name, 'phone': phone},
      );
      return ParticipantItem.fromJson(dataMap(response));
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } on FormatException {
      throw const ApiException('Respuesta inesperada del servidor.');
    }
  }

  @override
  Future<ParticipantItem> update(
    int drawId,
    int participantId,
    String name,
    String phone,
  ) async {
    try {
      final response = await _dio.patch<Map<String, dynamic>>(
        '/draws/$drawId/participants/$participantId',
        data: {'name': name, 'phone': phone},
      );
      return ParticipantItem.fromJson(dataMap(response));
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } on FormatException {
      throw const ApiException('Respuesta inesperada del servidor.');
    }
  }

  @override
  Future<void> delete(int drawId, int participantId) async {
    try {
      await _dio.delete<void>('/draws/$drawId/participants/$participantId');
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    }
  }
}
