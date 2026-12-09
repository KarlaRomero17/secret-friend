import 'package:amigo_secreto/core/network/api_client.dart';
import 'package:amigo_secreto/features/notifications/data/repositories/notifications_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fakes.dart';

void main() {
  NotificationsRepositoryImpl build(FakeHttpAdapter adapter) {
    final dio = Dio(BaseOptions(baseUrl: 'http://test/api'))
      ..httpClientAdapter = adapter;
    return NotificationsRepositoryImpl(
      dio: ApiClient(tokenStorage: MemoryTokenStorage(), dio: dio).dio,
    );
  }

  test('lista notificaciones parseando el panel', () async {
    final adapter = FakeHttpAdapter(
      (_) => jsonBody({
        'data': [
          {
            'id': 21,
            'draw_id': 10,
            'participant_id': 1,
            'participant_name': 'Ana',
            'phone_masked': '••• 8888',
            'status': 'failed',
            'status_label': 'Fallido',
            'attempts': 2,
            'error_message': 'Temporalmente no disponible',
            'sent_at': null,
            'delivered_at': null,
            'read_at': null,
          },
        ],
      }, 200),
    );

    final items = await build(adapter).list(10);

    expect(items.single.participantName, 'Ana');
    expect(items.single.phoneMasked, '••• 8888');
    expect(items.single.isFailed, isTrue);
    expect(adapter.requests.single.path, '/draws/10/notifications');
  });

  test(
    'notify devuelve dispatched_count y retry usa la ruta individual',
    () async {
      final adapter = FakeHttpAdapter((options) {
        if (options.path.endsWith('/notify')) {
          return jsonBody({
            'data': {
              'draw': {'id': 10},
              'dispatched_count': 3,
            },
          }, 202);
        }
        return jsonBody({
          'data': {
            'id': 21,
            'draw_id': 10,
            'participant_id': 1,
            'participant_name': 'Ana',
            'phone_masked': '••• 8888',
            'status': 'queued',
            'status_label': 'En cola',
            'attempts': 2,
            'error_message': null,
            'sent_at': null,
            'delivered_at': null,
            'read_at': null,
          },
        }, 202);
      });
      final repository = build(adapter);

      expect(await repository.notify(10), 3);
      final retried = await repository.retry(10, 21);

      expect(retried.status, 'queued');
      expect(
        adapter.requests.map((r) => r.path),
        contains('/draws/10/notifications/21/retry'),
      );
    },
  );
}
