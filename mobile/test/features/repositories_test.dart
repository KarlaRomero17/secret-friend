import 'package:amigo_secreto/core/network/api_client.dart';
import 'package:amigo_secreto/features/dashboard/data/repositories/dashboard_repository.dart';
import 'package:amigo_secreto/features/draws/data/repositories/draws_repository.dart';
import 'package:amigo_secreto/features/exclusions/data/repositories/exclusions_repository.dart';
import 'package:amigo_secreto/features/participants/data/repositories/participants_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fakes.dart';

void main() {
  Dio dioWith(FakeHttpAdapter adapter) {
    final dio = Dio(BaseOptions(baseUrl: 'http://test/api'))
      ..httpClientAdapter = adapter;
    return ApiClient(tokenStorage: MemoryTokenStorage(), dio: dio).dio;
  }

  test('draws: parsea la lista y formatea la fecha al crear', () async {
    final adapter = FakeHttpAdapter((options) {
      if (options.method == 'GET') {
        return jsonBody({
          'data': [
            {
              'id': 10,
              'name': 'Navidad',
              'description': null,
              'event_date': '2026-12-24',
              'budget': '25.50',
              'status': 'prepared',
              'status_label': 'Preparado',
              'drawn_at': null,
              'participants_count': 4,
              'notifications_count': 0,
            },
          ],
        }, 200);
      }
      return jsonBody({
        'data': {
          'id': 11,
          'name': options.data['name'],
          'description': null,
          'event_date': options.data['event_date'],
          'budget': '20.00',
          'status': 'draft',
          'status_label': 'Borrador',
          'drawn_at': null,
          'participants_count': 0,
          'notifications_count': 0,
        },
      }, 201);
    });
    final repository = DrawsRepositoryImpl(dio: dioWith(adapter));

    final draws = await repository.list(status: 'prepared');
    expect(draws.single.name, 'Navidad');
    expect(draws.single.budget, 25.50);
    expect(adapter.requests.last.queryParameters['status'], 'prepared');

    final created = await repository.create(
      name: 'Nuevo',
      description: null,
      eventDate: DateTime(2026, 12, 24),
      budget: 20,
    );
    expect(created.eventDate, DateTime(2026, 12, 24));
    expect(adapter.requests.last.data['event_date'], '2026-12-24');
  });

  test('participants y exclusions usan las rutas anidadas', () async {
    final adapter = FakeHttpAdapter((options) {
      if (options.path.contains('/exclusions')) {
        return jsonBody({
          'data': [
            {
              'id': 5,
              'draw_id': 10,
              'participant_id': 1,
              'participant_name': 'Ana',
              'excluded_participant_id': 2,
              'excluded_participant_name': 'Miguel',
            },
          ],
        }, 200);
      }
      return jsonBody({
        'data': [
          {'id': 1, 'draw_id': 10, 'name': 'Ana', 'phone': '+50377778888'},
        ],
      }, 200);
    });

    final dio = dioWith(adapter);
    final participants = await ParticipantsRepositoryImpl(dio: dio).list(10);
    final exclusions = await ExclusionsRepositoryImpl(dio: dio).list(10);

    expect(participants.single.phone, '+50377778888');
    expect(exclusions.single.participantName, 'Ana');
    expect(
      adapter.requests.map((r) => r.path),
      contains('/draws/10/exclusions'),
    );
  });

  test('dashboard parsea los conteos por estado', () async {
    final adapter = FakeHttpAdapter(
      (_) => jsonBody({
        'data': {
          'total_draws': 3,
          'draft_draws': 1,
          'active_draws': 1,
          'finished_draws': 1,
          'upcoming_exchanges': 2,
          'notifications_by_status': {'pending': 2, 'failed': 1},
        },
      }, 200),
    );

    final summary = await DashboardRepositoryImpl(dio: dioWith(adapter))
        .fetchSummary();

    expect(summary.totalDraws, 3);
    expect(summary.notificationCount('failed'), 1);
    expect(summary.notificationCount('sent'), 0);
  });
}
