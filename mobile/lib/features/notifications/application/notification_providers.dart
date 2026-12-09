import 'package:amigo_secreto/features/notifications/data/models/notification_item.dart';
import 'package:amigo_secreto/features/notifications/data/repositories/notifications_repository.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

final notificationsProvider = FutureProvider.autoDispose
    .family<List<NotificationItem>, int>(
      (ref, drawId) => ref.watch(notificationsRepositoryProvider).list(drawId),
    );
