import 'package:amigo_secreto/features/exclusions/data/models/draw_exclusion_item.dart';
import 'package:amigo_secreto/features/exclusions/data/repositories/exclusions_repository.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

final exclusionsProvider = FutureProvider.autoDispose
    .family<List<DrawExclusionItem>, int>(
      (ref, drawId) => ref.watch(exclusionsRepositoryProvider).list(drawId),
    );
