import 'package:amigo_secreto/core/network/api_client.dart';
import 'package:amigo_secreto/core/network/api_exception.dart';
import 'package:amigo_secreto/features/auth/data/repositories/auth_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

import '../../support/fakes.dart';

void main() {
  AuthRepository buildRepository(
    FakeHttpAdapter adapter,
    MemoryTokenStorage storage,
  ) {
    final dio = Dio(BaseOptions(baseUrl: 'http://test/api'))
      ..httpClientAdapter = adapter;
    final client = ApiClient(tokenStorage: storage, dio: dio);
    return AuthRepositoryImpl(dio: client.dio, tokenStorage: storage);
  }

  test('register guarda el token y devuelve el usuario', () async {
    final storage = MemoryTokenStorage();
    final adapter = FakeHttpAdapter(
      (_) => jsonBody({
        'data': {
          'user': {
            'id': 7,
            'name': 'Karla',
            'email': 'karla@example.com',
            'created_at': '2026-12-09T00:00:00.000Z',
          },
          'token': 'abc123',
        },
      }, 201),
    );
    final repository = buildRepository(adapter, storage);

    final session = await repository.register(
      name: 'Karla',
      email: 'karla@example.com',
      password: 'secreto123',
    );

    expect(session.user.id, 7);
    expect(session.user.email, 'karla@example.com');
    expect(storage.value, 'abc123');

    final request = adapter.requests.single;
    expect(request.path, '/auth/register');
    expect(request.data['password_confirmation'], 'secreto123');
  });

  test('login con credenciales inválidas expone el error del campo', () async {
    final storage = MemoryTokenStorage();
    final adapter = FakeHttpAdapter(
      (_) => jsonBody({
        'message': 'Las credenciales no coinciden con nuestros registros.',
        'errors': {
          'email': ['Las credenciales no coinciden con nuestros registros.'],
        },
      }, 422),
    );
    final repository = buildRepository(adapter, storage);

    await expectLater(
      repository.login(email: 'karla@example.com', password: 'incorrecta'),
      throwsA(
        isA<ApiException>()
            .having((e) => e.statusCode, 'statusCode', 422)
            .having(
              (e) => e.fieldError('email'),
              'fieldError(email)',
              'Las credenciales no coinciden con nuestros registros.',
            ),
      ),
    );

    expect(storage.value, isNull);
  });

  test('logout limpia el token local aunque el servidor falle', () async {
    final storage = MemoryTokenStorage()..value = 'token123';
    final adapter = FakeHttpAdapter(
      (_) => jsonBody({'message': 'Error del servidor.'}, 500),
    );
    final repository = buildRepository(adapter, storage);

    await expectLater(repository.logout(), throwsA(isA<ApiException>()));

    expect(storage.value, isNull);
  });
}
