import 'package:amigo_secreto/core/network/api_exception.dart';
import 'package:amigo_secreto/core/network/token_storage.dart';
import 'package:amigo_secreto/features/auth/data/models/app_user.dart';
import 'package:dio/dio.dart';

class AuthSession {
  const AuthSession({required this.user, required this.token});

  final AppUser user;
  final String token;
}

abstract interface class AuthRepository {
  Future<AuthSession> register({
    required String name,
    required String email,
    required String password,
    String deviceName,
  });

  Future<AuthSession> login({
    required String email,
    required String password,
    String deviceName,
  });

  Future<void> logout();

  Future<AppUser> me();

  Future<void> forgotPassword(String email);

  Future<void> resetPassword({
    required String token,
    required String email,
    required String password,
  });
}

class AuthRepositoryImpl implements AuthRepository {
  AuthRepositoryImpl({required this._dio, required this._tokenStorage});

  final Dio _dio;
  final TokenStorage _tokenStorage;

  @override
  Future<AuthSession> register({
    required String name,
    required String email,
    required String password,
    String deviceName = 'android',
  }) async {
    final session = await _postSession('/auth/register', {
      'name': name,
      'email': email,
      'password': password,
      'password_confirmation': password,
      'device_name': deviceName,
    });
    await _tokenStorage.write(session.token);
    return session;
  }

  @override
  Future<AuthSession> login({
    required String email,
    required String password,
    String deviceName = 'android',
  }) async {
    final session = await _postSession('/auth/login', {
      'email': email,
      'password': password,
      'device_name': deviceName,
    });
    await _tokenStorage.write(session.token);
    return session;
  }

  @override
  Future<void> logout() async {
    try {
      await _dio.post<void>('/auth/logout');
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } finally {
      await _tokenStorage.delete();
    }
  }

  @override
  Future<AppUser> me() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>('/auth/me');
      return AppUser.fromJson(_dataOf(response));
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } on FormatException {
      throw const ApiException('Respuesta inesperada del servidor.');
    }
  }

  @override
  Future<void> forgotPassword(String email) async {
    try {
      await _dio.post<void>('/auth/forgot-password', data: {'email': email});
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    }
  }

  @override
  Future<void> resetPassword({
    required String token,
    required String email,
    required String password,
  }) async {
    try {
      await _dio.post<void>(
        '/auth/reset-password',
        data: {
          'token': token,
          'email': email,
          'password': password,
          'password_confirmation': password,
        },
      );
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    }
  }

  Future<AuthSession> _postSession(
    String path,
    Map<String, dynamic> payload,
  ) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        path,
        data: payload,
      );
      final data = _dataOf(response);
      final userJson = data['user'];
      final token = data['token'];

      if (userJson is! Map<String, dynamic> || token is! String) {
        throw const FormatException('Sesión incompleta');
      }

      return AuthSession(user: AppUser.fromJson(userJson), token: token);
    } on DioException catch (error) {
      throw ApiException.fromDio(error);
    } on FormatException {
      throw const ApiException('Respuesta inesperada del servidor.');
    }
  }

  Map<String, dynamic> _dataOf(Response<Map<String, dynamic>> response) {
    final data = response.data?['data'];
    if (data is! Map<String, dynamic>) {
      throw const FormatException('Falta data');
    }
    return data;
  }
}
