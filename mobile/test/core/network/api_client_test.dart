import 'package:amigo_secreto/core/network/api_client.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

import '../../support/fakes.dart';

void main() {
  ApiClient buildClient(
    FakeHttpAdapter adapter,
    MemoryTokenStorage storage, {
    void Function()? onUnauthorized,
  }) {
    final dio = Dio(BaseOptions(baseUrl: 'http://test/api'))
      ..httpClientAdapter = adapter;
    return ApiClient(
      tokenStorage: storage,
      dio: dio,
      onUnauthorized: onUnauthorized,
    );
  }

  test('adjunta el token almacenado como Bearer', () async {
    final storage = MemoryTokenStorage()..value = 'token123';
    final adapter = FakeHttpAdapter(
      (_) => jsonBody({
        'data': {
          'user': {'id': 1, 'name': 'Karla', 'email': 'k@example.com'},
        },
      }, 200),
    );
    final client = buildClient(adapter, storage);

    await client.dio.get<void>('/auth/me');

    expect(adapter.requests.single.headers['Authorization'], 'Bearer token123');
  });

  test('ante un 401 con token limpia la sesión y avisa', () async {
    final storage = MemoryTokenStorage()..value = 'token123';
    var unauthorizedCalls = 0;
    final adapter = FakeHttpAdapter(
      (_) => jsonBody({'message': 'No autenticado.'}, 401),
    );
    final client = buildClient(
      adapter,
      storage,
      onUnauthorized: () => unauthorizedCalls++,
    );

    await expectLater(
      client.dio.get<void>('/auth/me'),
      throwsA(isA<DioException>()),
    );

    expect(storage.value, isNull);
    expect(unauthorizedCalls, 1);
  });

  test('un 422 de login no limpia sesión ni avisa unauthorized', () async {
    final storage = MemoryTokenStorage();
    var unauthorizedCalls = 0;
    final adapter = FakeHttpAdapter(
      (_) => jsonBody({
        'message': 'Las credenciales no coinciden.',
        'errors': {
          'email': ['Las credenciales no coinciden.'],
        },
      }, 422),
    );
    final client = buildClient(
      adapter,
      storage,
      onUnauthorized: () => unauthorizedCalls++,
    );

    await expectLater(
      client.dio.post<void>('/auth/login'),
      throwsA(isA<DioException>()),
    );

    expect(unauthorizedCalls, 0);
  });
}
