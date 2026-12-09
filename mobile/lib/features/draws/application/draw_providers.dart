import 'package:amigo_secreto/features/draws/data/models/draw_item.dart';
import 'package:amigo_secreto/features/draws/data/repositories/draws_repository.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

class DrawStatusFilterNotifier extends Notifier<String?> {
  @override
  String? build() => null;

  void set(String? status) => state = status;
}

final drawStatusFilterProvider =
    NotifierProvider<DrawStatusFilterNotifier, String?>(
      DrawStatusFilterNotifier.new,
    );

final drawsListProvider = FutureProvider.autoDispose
    .family<List<DrawItem>, String?>(
      (ref, status) => ref.watch(drawsRepositoryProvider).list(status: status),
    );

final drawDetailProvider = FutureProvider.autoDispose.family<DrawItem, int>(
  (ref, id) => ref.watch(drawsRepositoryProvider).getById(id),
);
