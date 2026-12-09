import 'dart:convert';
import 'dart:typed_data';

import 'package:amigo_secreto/core/network/api_exception.dart';
import 'package:amigo_secreto/core/network/token_storage.dart';
import 'package:amigo_secreto/features/auth/data/models/app_user.dart';
import 'package:amigo_secreto/features/auth/data/repositories/auth_repository.dart';
import 'package:amigo_secreto/features/dashboard/data/models/dashboard_summary.dart';
import 'package:amigo_secreto/features/dashboard/data/repositories/dashboard_repository.dart';
import 'package:amigo_secreto/features/draws/data/models/draw_item.dart';
import 'package:amigo_secreto/features/draws/data/repositories/draws_repository.dart';
import 'package:amigo_secreto/features/exclusions/data/models/draw_exclusion_item.dart';
import 'package:amigo_secreto/features/exclusions/data/repositories/exclusions_repository.dart';
import 'package:amigo_secreto/features/notifications/data/models/notification_item.dart';
import 'package:amigo_secreto/features/notifications/data/repositories/notifications_repository.dart';
import 'package:amigo_secreto/features/participants/data/models/participant_item.dart';
import 'package:amigo_secreto/features/participants/data/repositories/participants_repository.dart';
import 'package:dio/dio.dart';

class MemoryTokenStorage implements TokenStorage {
  String? value;

  @override
  Future<void> delete() async => value = null;

  @override
  Future<String?> read() async => value;

  @override
  Future<void> write(String token) async => value = token;
}

typedef FakeHandler = ResponseBody Function(RequestOptions options);

class FakeHttpAdapter implements HttpClientAdapter {
  FakeHttpAdapter(this.handler);

  final FakeHandler handler;
  final List<RequestOptions> requests = [];

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    requests.add(options);
    return handler(options);
  }

  @override
  void close({bool force = false}) {}
}

ResponseBody jsonBody(Object data, int statusCode) {
  return ResponseBody.fromString(
    jsonEncode(data),
    statusCode,
    headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    },
  );
}

class FakeAuthRepository implements AuthRepository {
  FakeAuthRepository({this.loginError});

  final ApiException? loginError;
  int loginCalls = 0;

  static const user = AppUser(
    id: 1,
    name: 'Karla Ejemplo',
    email: 'karla@example.com',
  );

  @override
  Future<AuthSession> login({
    required String email,
    required String password,
    String deviceName = 'android',
  }) async {
    loginCalls++;
    if (loginError != null) throw loginError!;
    return const AuthSession(user: user, token: 'fake-token');
  }

  @override
  Future<AuthSession> register({
    required String name,
    required String email,
    required String password,
    String deviceName = 'android',
  }) async {
    return const AuthSession(user: user, token: 'fake-token');
  }

  @override
  Future<AppUser> me() async => user;

  @override
  Future<void> logout() async {}

  @override
  Future<void> forgotPassword(String email) async {}

  @override
  Future<void> resetPassword({
    required String token,
    required String email,
    required String password,
  }) async {}
}

class FakeDashboardRepository implements DashboardRepository {
  @override
  Future<DashboardSummary> fetchSummary() async {
    return const DashboardSummary(
      totalDraws: 2,
      draftDraws: 1,
      activeDraws: 1,
      upcomingExchanges: 2,
      notificationsByStatus: {'pending': 0, 'failed': 0},
    );
  }
}

class FakeDrawsRepository implements DrawsRepository {
  FakeDrawsRepository({List<DrawItem>? items}) : items = items ?? _defaults();

  final List<DrawItem> items;
  int? executedId;

  static List<DrawItem> _defaults() {
    return [
      DrawItem(
        id: 10,
        name: 'Intercambio familiar',
        eventDate: DateTime.now().add(const Duration(days: 12)),
        budget: 25,
        status: 'prepared',
        statusLabel: 'Preparado',
        participantsCount: 4,
      ),
    ];
  }

  @override
  Future<List<DrawItem>> list({String? status}) async {
    if (status == null) return items;
    return items.where((d) => d.status == status).toList();
  }

  @override
  Future<DrawItem> getById(int id) async {
    return items.firstWhere((d) => d.id == id);
  }

  @override
  Future<DrawItem> create({
    required String name,
    required String? description,
    required DateTime eventDate,
    required double? budget,
  }) async {
    return DrawItem(
      id: 99,
      name: name,
      description: description,
      eventDate: eventDate,
      budget: budget,
      status: 'draft',
      statusLabel: 'Borrador',
    );
  }

  @override
  Future<DrawItem> update(
    int id, {
    String? name,
    String? description,
    DateTime? eventDate,
    double? budget,
  }) async {
    final current = await getById(id);
    return DrawItem(
      id: current.id,
      name: name ?? current.name,
      description: description ?? current.description,
      eventDate: eventDate ?? current.eventDate,
      budget: budget ?? current.budget,
      status: current.status,
      statusLabel: current.statusLabel,
      participantsCount: current.participantsCount,
      notificationsCount: current.notificationsCount,
    );
  }

  @override
  Future<void> delete(int id) async {}

  @override
  Future<DrawItem> execute(int id) async {
    executedId = id;
    final current = await getById(id);
    return DrawItem(
      id: current.id,
      name: current.name,
      description: current.description,
      eventDate: current.eventDate,
      budget: current.budget,
      status: 'drawn',
      statusLabel: 'Sorteado',
      drawnAt: DateTime.now(),
      participantsCount: current.participantsCount,
      notificationsCount: current.participantsCount,
    );
  }

  @override
  Future<DrawItem> redraw(int id) => execute(id);
}

class FakeParticipantsRepository implements ParticipantsRepository {
  final List<ParticipantItem> items = const [
    ParticipantItem(id: 1, drawId: 10, name: 'Ana', phone: '+50377778888'),
    ParticipantItem(id: 2, drawId: 10, name: 'Miguel', phone: '+50366665555'),
  ];

  @override
  Future<List<ParticipantItem>> list(int drawId) async => items;

  @override
  Future<ParticipantItem> create(int drawId, String name, String phone) async {
    return ParticipantItem(id: 3, drawId: drawId, name: name, phone: phone);
  }

  @override
  Future<ParticipantItem> update(
    int drawId,
    int participantId,
    String name,
    String phone,
  ) async {
    return ParticipantItem(
      id: participantId,
      drawId: drawId,
      name: name,
      phone: phone,
    );
  }

  @override
  Future<void> delete(int drawId, int participantId) async {}
}

class FakeExclusionsRepository implements ExclusionsRepository {
  @override
  Future<List<DrawExclusionItem>> list(int drawId) async => const [];

  @override
  Future<DrawExclusionItem> create(
    int drawId,
    int participantId,
    int excludedParticipantId,
  ) async {
    return DrawExclusionItem(
      id: 5,
      drawId: drawId,
      participantId: participantId,
      excludedParticipantId: excludedParticipantId,
    );
  }

  @override
  Future<void> delete(int drawId, int exclusionId) async {}
}

class FakeNotificationsRepository implements NotificationsRepository {
  final List<int> retryCalls = [];
  int notifyCalls = 0;

  @override
  Future<List<NotificationItem>> list(int drawId) async {
    return [
      NotificationItem(
        id: 21,
        drawId: drawId,
        participantId: 1,
        participantName: 'Ana',
        phoneMasked: '••• 8888',
        channel: 'sms',
        status: 'failed',
        statusLabel: 'Fallido',
        attempts: 2,
        errorMessage: 'No se pudo entregar el mensaje.',
      ),
      const NotificationItem(
        id: 22,
        drawId: 10,
        participantId: 2,
        participantName: 'Miguel',
        phoneMasked: '••• 5555',
        status: 'pending',
        statusLabel: 'Pendiente',
      ),
    ];
  }

  @override
  Future<int> notify(int drawId) async {
    notifyCalls++;
    return 1;
  }

  @override
  Future<NotificationItem> retry(int drawId, int notificationId) async {
    retryCalls.add(notificationId);
    return NotificationItem(
      id: notificationId,
      drawId: drawId,
      participantId: 1,
      participantName: 'Ana',
      phoneMasked: '••• 8888',
      status: 'queued',
      statusLabel: 'En cola',
    );
  }
}
