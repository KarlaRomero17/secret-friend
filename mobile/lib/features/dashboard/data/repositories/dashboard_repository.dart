import 'package:amigo_secreto/core/network/api_exception.dart';
import 'package:amigo_secreto/core/network/api_providers.dart';
import 'package:amigo_secreto/core/network/api_response.dart';
import 'package:amigo_secreto/features/dashboard/data/models/dashboard_summary.dart';
import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

final dashboardRepositoryProvider = Provider<DashboardRepository>(
  (ref) => DashboardRepositoryImpl(dio: ref.watch(apiClientProvider).dio),
);

abstract interface class DashboardRepository {
  Future<DashboardSummary> fetchSummary();
}

class DashboardRepositoryImpl implements DashboardRepository {
  DashboardRepositoryImpl({required this._dio});

  final Dio _dio;

  @override
  Future<DashboardSummary> fetchSummary() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/dashboard/summary',
      );
      return DashboardSummary.fromJson(dataMap(response));
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } on FormatException {
      throw const ApiException('Respuesta inesperada del servidor.');
    }
  }
}
